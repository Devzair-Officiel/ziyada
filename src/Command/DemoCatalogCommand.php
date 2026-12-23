<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Category;
use App\Entity\Media;
use App\Entity\Product;
use App\Enum\MediaType;
use App\Enum\NetQuantityUnit;
use App\Service\MediaFileManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Catalogue de démonstration, réservé au développement : 2 catégories et 22 produits fictifs
 * avec images de test, pour regarder la page catégorie et sa pagination avec des données réalistes.
 *
 *   - « Huiles (démo) » (demo-huiles) : 18 produits dont 17 listés, soit 2 pages de 16, avec les
 *     cas d'affichage (nouveautés, ruptures, pause qualité, promo, sans accroche, sans contenance,
 *     titres longs, sans image, vidéo YouTube en premier média) et un produit non disponible,
 *     absent de la page ;
 *   - « Savons (démo) » (demo-savons) : 4 produits.
 *
 * Garde-fous :
 *   - service enregistré en dev et en test seulement (#[When]), et refus explicite ailleurs ;
 *   - slugs préfixés « demo- » ; aucune donnée existante n'est modifiée ;
 *   - un seul lancement : si les données de démonstration existent déjà, la commande s'arrête ;
 *   - --purge supprime, après confirmation, uniquement les catégories et produits créés par cette
 *     commande (liste fixe de slugs) et leurs fichiers image, variantes comprises ;
 *   - écriture en base dans une transaction unique ; produits et catégories en noindex.
 *
 * Images : PNG 1200×1200 dessinés avec GD (aplat, silhouette, mention « DÉMO »), puis enregistrés
 * comme un upload de l'admin (MediaFileManager : WebP et variantes, fichiers « demo-… »).
 *
 *   bin/console app:demo:catalog
 *   bin/console app:demo:catalog --purge
 */
#[When('dev')]
#[When('test')]
#[AsCommand(
    name: 'app:demo:catalog',
    description: 'Crée un catalogue de démonstration (2 catégories, 22 produits fictifs) ; --purge le supprime. Dev uniquement.',
)]
final class DemoCatalogCommand extends Command
{
    public const ALLOWED_ENVIRONMENTS = ['dev', 'test'];

    /** Vidéo publique et neutre (Big Buck Bunny, Blender Foundation, licence CC BY). */
    public const VIDEO_URL = 'https://www.youtube.com/watch?v=aqz-KE-bpKQ';

    private const DESCRIPTION = '<p>Produit fictif de démonstration, créé par la commande app:demo:catalog. Il n\'est pas en vente.</p>';
    private const IMAGE_SIZE = 1200;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MediaFileManager $mediaFileManager,
        private readonly ValidatorInterface $validator,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('purge', null, InputOption::VALUE_NONE, 'Supprime les catégories et produits de démonstration et leurs images.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!\in_array($this->environment, self::ALLOWED_ENVIRONMENTS, true)) {
            $io->error(\sprintf('Commande réservée au développement : refusée dans l\'environnement « %s ».', $this->environment));

            return Command::FAILURE;
        }

        return $input->getOption('purge') ? $this->purge($io) : $this->create($io);
    }

    private function create(SymfonyStyle $io): int
    {
        [$categories, $products] = $this->findExisting();
        if ($categories !== [] || $products !== []) {
            $io->error(\sprintf(
                'Des données de démonstration existent déjà (%d catégorie(s), %d produit(s)) : rien n\'a été créé. Lancez d\'abord app:demo:catalog --purge.',
                \count($categories),
                \count($products),
            ));

            return Command::FAILURE;
        }

        /** @var list<Media> $storedMedias fichiers écrits, à supprimer si l'enregistrement échoue */
        $storedMedias = [];

        try {
            $entities = [];
            foreach ($this->catalog() as $categoryData) {
                $category = (new Category())
                    ->setTitle($categoryData['title'])
                    ->setSlug($categoryData['slug'])
                    ->setintro($categoryData['intro'])
                    ->setDescription($categoryData['description'])
                    ->setIsMega(false);
                $category->setSeoNoindex(true);
                $entities[] = $category;

                foreach ($categoryData['products'] as $index => $data) {
                    $product = $this->buildProduct($data, $category);
                    $entities[] = $product;
                    $storedMedias = [...$storedMedias, ...$this->attachMedias($product, $data, $categoryData['shape'], $index)];
                }
            }

            foreach ($entities as $entity) {
                $violations = $this->validator->validate($entity);
                if (\count($violations) > 0) {
                    throw new \LogicException(\sprintf('Donnée de démonstration invalide (%s) : %s', $entity->getSlug(), (string) $violations));
                }
            }

            $this->em->wrapInTransaction(function () use ($entities): void {
                foreach ($entities as $entity) {
                    $this->em->persist($entity);
                }
            });
        } catch (\Throwable $e) {
            foreach ($storedMedias as $media) {
                $this->mediaFileManager->removeFile($media);
            }

            throw $e;
        }

        $io->success(\sprintf('Catalogue de démonstration créé : %d catégories, %d produits, %d images.', \count($this->catalog()), $this->productCount(), \count($storedMedias)));
        $io->listing([
            '/categorie/demo-huiles (et ?page=2)',
            '/categorie/demo-savons',
        ]);
        $io->note('Pour tout supprimer : bin/console app:demo:catalog --purge');

        return Command::SUCCESS;
    }

    private function purge(SymfonyStyle $io): int
    {
        [$categories, $products] = $this->findExisting();
        if ($categories === [] && $products === []) {
            $io->success('Aucune donnée de démonstration : rien à supprimer.');

            return Command::SUCCESS;
        }

        if (!$io->confirm(\sprintf('Supprimer %d catégorie(s) et %d produit(s) de démonstration, avec leurs images ?', \count($categories), \count($products)), false)) {
            $io->warning('Suppression annulée : rien n\'a été modifié.');

            return Command::FAILURE;
        }

        $medias = [];
        foreach ($products as $product) {
            foreach ($product->getMedias() as $media) {
                $medias[] = $media;
            }
        }

        $this->em->wrapInTransaction(function () use ($categories, $products): void {
            foreach ($products as $product) {
                $this->em->remove($product);
            }
            foreach ($categories as $category) {
                $this->em->remove($category);
            }
        });

        // Fichiers supprimés après la validation de la transaction : un échec en base les laisse en place.
        foreach ($medias as $media) {
            $this->mediaFileManager->removeFile($media);
        }

        $io->success(\sprintf('Supprimé : %d catégorie(s), %d produit(s) et leurs images.', \count($categories), \count($products)));

        return Command::SUCCESS;
    }

    /**
     * Catégories et produits de démonstration présents en base, cherchés par la liste fixe des
     * slugs de cette commande : un produit « demo-… » créé à la main n'est jamais touché.
     *
     * @return array{list<Category>, list<Product>}
     */
    private function findExisting(): array
    {
        $categorySlugs = [];
        $productSlugs = [];
        foreach ($this->catalog() as $categoryData) {
            $categorySlugs[] = $categoryData['slug'];
            foreach ($categoryData['products'] as $data) {
                $productSlugs[] = $data['slug'];
            }
        }

        /** @var list<Category> $categories */
        $categories = $this->em->getRepository(Category::class)->findBy(['slug' => $categorySlugs]);
        /** @var list<Product> $products */
        $products = $this->em->getRepository(Product::class)->findBy(['slug' => $productSlugs]);

        return [$categories, $products];
    }

    /**
     * @param array{slug: string, title: string, price: int, solde?: int, stock?: int, accroche?: string, quantity?: int, new?: bool, unavailable?: bool, hold?: bool, images?: int, video?: bool} $data
     */
    private function buildProduct(array $data, Category $category): Product
    {
        $unit = str_starts_with($data['slug'], 'demo-savon') ? NetQuantityUnit::G : NetQuantityUnit::Ml;

        $product = (new Product())
            ->setTitle($data['title'])
            ->setSlug($data['slug'])
            ->setDescription(self::DESCRIPTION)
            ->setAccroche($data['accroche'] ?? null)
            ->setRegularPrice($data['price'])
            ->setSoldePrice($data['solde'] ?? null)
            ->setIsSpecialOffer(isset($data['solde']))
            ->setStock($data['stock'] ?? 25)
            ->setWeightGrams(250)
            ->setIsAvailable(!($data['unavailable'] ?? false))
            ->setIsNewArrival($data['new'] ?? false);

        if (isset($data['quantity'])) {
            $product->setNetQuantity($data['quantity'])->setNetQuantityUnit($unit);
        }

        if ($data['hold'] ?? false) {
            $product
                ->setQualityHoldLabel('Lot en contrôle')
                ->setQualityHoldReason('Pause fictive de démonstration : aucun lot réel n\'est concerné.');
        }

        $product->setSeoNoindex(true);
        $product->addCategory($category);

        return $product;
    }

    /**
     * Images générées (et vidéo YouTube en premier média si demandé), positions à partir de 1
     * comme dans l'admin ; la couverture est toujours une image.
     *
     * @param array{slug: string, title: string, images?: int, video?: bool} $data
     *
     * @return list<Media> médias dont le fichier a été écrit
     */
    private function attachMedias(Product $product, array $data, string $shape, int $index): array
    {
        $position = 1;

        if ($data['video'] ?? false) {
            $product->addMedia((new Media())
                ->setType(MediaType::Video)
                ->setVideoUrl(self::VIDEO_URL)
                ->setAlt('Vidéo de démonstration : '.$data['title'])
                ->setPosition($position++)
                ->setIsCover(false));
        }

        $stored = [];
        $imageCount = $data['images'] ?? 1;
        for ($i = 0; $i < $imageCount; ++$i) {
            $media = (new Media())
                ->setType(MediaType::Image)
                ->setFilename($this->storeImage($product, $shape, $index + $i))
                ->setAlt('Visuel de démonstration : '.$data['title'].($i > 0 ? ', vue '.($i + 1) : ''))
                ->setPosition($position++)
                ->setIsCover($i === 0);
            $product->addMedia($media);
            $stored[] = $media;
        }

        return $stored;
    }

    /**
     * Dessine le visuel PNG puis l'enregistre comme un upload de l'admin (WebP et variantes).
     * Le nom final reprend le slug du produit : « demo-…-<aléa>.webp ».
     */
    private function storeImage(Product $product, string $shape, int $variant): string
    {
        $path = \tempnam(\sys_get_temp_dir(), 'demo-');
        if ($path === false) {
            throw new \RuntimeException('Impossible de créer un fichier temporaire pour l\'image de démonstration.');
        }

        $image = $this->drawImage($shape, $variant);
        if (!\imagepng($image, $path)) {
            throw new \RuntimeException('Impossible d\'écrire l\'image de démonstration.');
        }

        return $this->mediaFileManager->storeProductFile(new UploadedFile($path, 'demo.png', 'image/png', null, true), $product);
    }

    /**
     * Aplat de couleur, silhouette de flacon (ou de savon) et mention « DÉMO ».
     */
    private function drawImage(string $shape, int $variant): \GdImage
    {
        $palette = [[0xE8, 0xD9, 0xC0], [0xD4, 0xE2, 0xD0], [0xE6, 0xD3, 0xD8], [0xD3, 0xDD, 0xE8], [0xEC, 0xE3, 0xC8], [0xDA, 0xD3, 0xE6]];
        [$r, $g, $b] = $palette[$variant % \count($palette)];

        $size = self::IMAGE_SIZE;
        $image = \imagecreatetruecolor($size, $size);
        if ($image === false) {
            throw new \RuntimeException('GD indisponible : impossible de dessiner l\'image de démonstration.');
        }

        $background = $this->color($image, $r, $g, $b);
        $ink = $this->color($image, (int) ($r * 0.55), (int) ($g * 0.55), (int) ($b * 0.55));
        \imagefilledrectangle($image, 0, 0, $size - 1, $size - 1, $background);

        if ($shape === 'bar') {
            \imagefilledrectangle($image, 380, 470, 820, 790, $ink);
            \imagefilledrectangle($image, 340, 510, 860, 750, $ink);
            foreach ([[380, 510], [820, 510], [380, 750], [820, 750]] as [$x, $y]) {
                \imagefilledellipse($image, $x, $y, 80, 80, $ink);
            }
        } else {
            \imagefilledrectangle($image, 545, 230, 655, 310, $ink);
            \imagefilledrectangle($image, 565, 310, 635, 400, $ink);
            \imagefilledellipse($image, 600, 480, 300, 180, $ink);
            \imagefilledrectangle($image, 450, 480, 750, 880, $ink);
            \imagefilledellipse($image, 600, 880, 300, 90, $ink);
        }

        // « DEMO » en police intégrée (9×15 px) agrandie 8 fois, puis l'accent du E dessiné à la main.
        $text = \imagecreatetruecolor(36, 15);
        if ($text === false) {
            throw new \RuntimeException('GD indisponible : impossible de dessiner l\'image de démonstration.');
        }
        \imagefilledrectangle($text, 0, 0, 35, 14, $this->color($text, $r, $g, $b));
        \imagestring($text, 5, 0, 0, 'DEMO', $this->color($text, (int) ($r * 0.55), (int) ($g * 0.55), (int) ($b * 0.55)));
        \imagecopyresized($image, $text, 456, 990, 0, 0, 288, 120, 36, 15);
        \imagefilledpolygon($image, [552, 1000, 576, 1000, 608, 966, 584, 966], $ink);

        return $image;
    }

    private function color(\GdImage $image, int $r, int $g, int $b): int
    {
        $color = \imagecolorallocate($image, $r, $g, $b);
        if ($color === false) {
            throw new \RuntimeException('GD : couleur impossible à allouer.');
        }

        return $color;
    }

    private function productCount(): int
    {
        return \array_sum(\array_map(static fn (array $category): int => \count($category['products']), $this->catalog()));
    }

    /**
     * Données fictives. Les cas d'affichage sont dans la 1re catégorie, triée par id comme la page,
     * qui ne liste pas le produit non disponible (Iris) : page 1 = 16 produits, page 2 = le dernier.
     *
     * @return list<array{slug: string, title: string, intro: string, description: string, shape: string, products: list<array{slug: string, title: string, price: int, solde?: int, stock?: int, accroche?: string, quantity?: int, new?: bool, unavailable?: bool, hold?: bool, images?: int, video?: bool}>}>
     */
    private function catalog(): array
    {
        return [
            [
                'slug' => 'demo-huiles',
                'title' => 'Huiles (démo)',
                'intro' => '<p>Catégorie fictive créée par la commande app:demo:catalog pour tester l\'affichage et la pagination de la page catégorie.</p>',
                'description' => '<p>Texte de démonstration, sans valeur commerciale. Pour en savoir plus sur les huiles végétales : <a href="https://fr.wikipedia.org/wiki/Huile_v%C3%A9g%C3%A9tale">article Wikipédia « Huile végétale »</a>.</p>',
                'shape' => 'bottle',
                'products' => [
                    ['slug' => 'demo-huile-ambre', 'title' => 'Huile démo Ambre', 'price' => 1290, 'accroche' => 'Produit fictif pour tester l\'affichage.', 'quantity' => 100, 'new' => true],
                    ['slug' => 'demo-huile-bleuet', 'title' => 'Huile démo Bleuet', 'price' => 1490, 'accroche' => 'Vidéo en premier, puis deux images.', 'quantity' => 50, 'video' => true, 'images' => 2],
                    ['slug' => 'demo-huile-cedre', 'title' => 'Huile démo Cèdre', 'price' => 990, 'accroche' => 'Produit fictif en rupture de stock.', 'quantity' => 100, 'stock' => 0],
                    ['slug' => 'demo-huile-dune', 'title' => 'Huile démo Dune', 'price' => 1990, 'solde' => 1490, 'accroche' => 'Produit fictif à prix promotionnel.', 'quantity' => 100],
                    ['slug' => 'demo-huile-ecorce', 'title' => 'Huile démo Écorce', 'price' => 1590, 'accroche' => 'Produit fictif en pause qualité.', 'quantity' => 50, 'hold' => true],
                    ['slug' => 'demo-huile-figue', 'title' => 'Huile démo Figue', 'price' => 1190, 'quantity' => 100],
                    ['slug' => 'demo-huile-galet', 'title' => 'Huile démo Galet au nom volontairement très long', 'price' => 1390, 'accroche' => 'Titre long pour tester le retour à la ligne.', 'quantity' => 100],
                    ['slug' => 'demo-huile-houle', 'title' => 'Huile démo Houle', 'price' => 1090, 'accroche' => 'Produit fictif sans image.', 'quantity' => 50, 'images' => 0],
                    ['slug' => 'demo-huile-iris', 'title' => 'Huile démo Iris', 'price' => 1290, 'accroche' => 'Produit fictif marqué non disponible.', 'quantity' => 100, 'unavailable' => true],
                    ['slug' => 'demo-huile-jade', 'title' => 'Huile démo Jade', 'price' => 1690, 'accroche' => 'Nouveauté fictive.', 'quantity' => 100, 'new' => true],
                    ['slug' => 'demo-huile-kaolin', 'title' => 'Huile démo Kaolin', 'price' => 890, 'accroche' => 'Produit fictif sans contenance renseignée.'],
                    ['slug' => 'demo-huile-lagune', 'title' => 'Huile démo Lagune', 'price' => 1490, 'quantity' => 50],
                    ['slug' => 'demo-huile-marne', 'title' => 'Huile démo Marne', 'price' => 1290, 'accroche' => 'Produit fictif pour tester l\'affichage.', 'quantity' => 100],
                    ['slug' => 'demo-huile-nacre', 'title' => 'Huile démo Nacre', 'price' => 2290, 'accroche' => 'Produit fictif pour tester l\'affichage.', 'quantity' => 100],
                    ['slug' => 'demo-huile-opale', 'title' => 'Huile démo Opale', 'price' => 1890, 'accroche' => 'Produit fictif pour tester l\'affichage.', 'quantity' => 50],
                    ['slug' => 'demo-huile-perle', 'title' => 'Huile démo Perle', 'price' => 1390, 'accroche' => 'Produit fictif pour tester l\'affichage.', 'quantity' => 100],
                    ['slug' => 'demo-huile-quartz', 'title' => 'Huile démo Quartz', 'price' => 1590, 'accroche' => 'Produit fictif en rupture, en fin de page 1.', 'quantity' => 100, 'stock' => 0],
                    ['slug' => 'demo-huile-rivage', 'title' => 'Huile démo Rivage au nom volontairement allongé', 'price' => 2490, 'accroche' => 'Nouveauté fictive au titre long, en page 2.', 'quantity' => 100, 'new' => true],
                ],
            ],
            [
                'slug' => 'demo-savons',
                'title' => 'Savons (démo)',
                'intro' => '<p>Catégorie fictive créée par la commande app:demo:catalog : une seule page de produits.</p>',
                'description' => '<p>Texte de démonstration, sans valeur commerciale. Pour en savoir plus sur la saponification : <a href="https://fr.wikipedia.org/wiki/Saponification">article Wikipédia « Saponification »</a>.</p>',
                'shape' => 'bar',
                'products' => [
                    ['slug' => 'demo-savon-argile', 'title' => 'Savon démo Argile', 'price' => 690, 'accroche' => 'Savon fictif pour tester l\'affichage.', 'quantity' => 100],
                    ['slug' => 'demo-savon-brume', 'title' => 'Savon démo Brume', 'price' => 750, 'accroche' => 'Savon fictif pour tester l\'affichage.', 'quantity' => 100],
                    ['slug' => 'demo-savon-craie', 'title' => 'Savon démo Craie', 'price' => 690, 'accroche' => 'Savon fictif pour tester l\'affichage.', 'quantity' => 120],
                    ['slug' => 'demo-savon-dalle', 'title' => 'Savon démo Dalle', 'price' => 820, 'accroche' => 'Savon fictif pour tester l\'affichage.', 'quantity' => 100],
                ],
            ],
        ];
    }
}
