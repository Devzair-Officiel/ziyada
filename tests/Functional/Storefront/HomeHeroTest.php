<?php

declare(strict_types=1);

namespace App\Tests\Functional\Storefront;

use App\Entity\Media;
use App\Entity\Product;
use App\Enum\MediaType;
use App\Storefront\StorefrontGlobalsProvider;
use App\Tests\Functional\Admin\AdminWebTestCase;
use App\Tests\HomeHeroImageFixture;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Haut de l'accueil, rappels et « À propos » (phase 2.2, PR 2b), page 1 seulement :
 * image plein écran sous l'en-tête transparent quand elle est déposée (préchargée, prioritaire,
 * cartes toutes en différé), fond kraft sans image, sans aucune URL d'image absente.
 * Les pages suivantes gardent le comportement de la catégorie.
 *
 * L'image est décrite par le Setting (HomeHeroImageFixture, clés aléatoires) : le gabarit ne lit
 * aucun fichier. Envoi, remplacement et suppression par l'admin : HomeHeroAdminTest.
 * Lien « À propos » selon la page a-propos : HeaderFooterTest (cycle de vie dans l'admin).
 */
final class HomeHeroTest extends AdminWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $command = new CommandTester((new Application($this->client->getKernel()))->find('app:setting:init'));
        $command->execute([]);
        $command->assertCommandIsSuccessful();

        // 17 produits avec image : une page 2, et une 1re carte à précharger.
        for ($i = 1; $i <= 17; ++$i) {
            $product = (new Product())
                ->setTitle(sprintf('Produit %02d', $i))
                ->setSlug(sprintf('produit-%02d', $i))
                ->setDescription('Description de test.')
                ->setRegularPrice(1290)
                ->setStock(10)
                ->setIsAvailable(true)
                ->addMedia((new Media())->setType(MediaType::Image)->setFilename(sprintf('produit-%02d.jpg', $i))->setAlt('Flacon')->setPosition(0));
            $this->em->persist($product);
        }
        $this->em->flush();
    }

    public function testFirstPageWithImageShowsItUnderTheTransparentHeader(): void
    {
        [$key, $portraitKey] = HomeHeroImageFixture::apply($this->em);

        $crawler = $this->home();

        self::assertCount(1, $crawler->filter('header.zy-header.zy-header--overlay'));
        self::assertCount(1, $crawler->filter('.zy-hero.zy-hero--image'));

        $source = $crawler->filter('.zy-hero__media picture source');
        self::assertCount(1, $source);
        self::assertSame('(orientation: portrait)', $source->attr('media'));
        self::assertSame(self::portraitSrcset($portraitKey), $source->attr('srcset'));
        self::assertSame('100vw', $source->attr('sizes'));
        self::assertSame(['1080', '1920'], [$source->attr('width'), $source->attr('height')]);

        $img = $crawler->filter('.zy-hero__media picture img.zy-hero__img');
        self::assertCount(1, $img);
        self::assertSame("/assets/images/home/accueil-{$key}-2560.webp", $img->attr('src'));
        self::assertSame(self::landscapeSrcset($key), $img->attr('srcset'));
        self::assertSame('100vw', $img->attr('sizes'));
        self::assertSame(['2560', '1707'], [$img->attr('width'), $img->attr('height')]);
        self::assertSame('', $img->attr('alt'), 'Image décorative.');
        self::assertSame('high', $img->attr('fetchpriority'));
        self::assertSame('eager', $img->attr('loading'));

        // Un préchargement par orientation, et plus celui de la 1re carte.
        $preloads = $crawler->filter('head link[rel="preload"][as="image"]');
        self::assertSame(
            [
                ['(orientation: portrait)', self::portraitSrcset($portraitKey), '100vw', 'high'],
                ['(orientation: landscape)', self::landscapeSrcset($key), '100vw', 'high'],
            ],
            $preloads->each(static fn (Crawler $link): array => [
                $link->attr('media'), $link->attr('imagesrcset'), $link->attr('imagesizes'), $link->attr('fetchpriority'),
            ]),
        );

        $this->assertAllCardsAreLazy($crawler);
    }

    public function testFirstPageWithoutImageKeepsAKraftTopAndTheOpaqueHeader(): void
    {
        $crawler = $this->home();

        self::assertCount(0, $crawler->filter('.zy-header--overlay'));
        self::assertCount(1, $crawler->filter('.zy-hero.zy-hero--plain'));
        self::assertCount(0, $crawler->filter('.zy-hero--image, .zy-hero__media, picture'));
        self::assertCount(0, $crawler->filter('head link[rel="preload"][as="image"]'));
        self::assertStringNotContainsString('/assets/images/home/', (string) $this->client->getResponse()->getContent(), 'Aucune URL vers une image absente.');

        $this->assertAllCardsAreLazy($crawler);
    }

    public function testIncompleteImageInTheDatabaseIsTreatedAsNoImage(): void
    {
        HomeHeroImageFixture::apply($this->em);
        // Donnée incomplète (modifiée à la main en base) : pas de portrait.
        $this->em->getConnection()->executeStatement('UPDATE setting SET home_hero_portrait_key = NULL');
        $globals = self::getContainer()->get(StorefrontGlobalsProvider::class);
        self::assertInstanceOf(StorefrontGlobalsProvider::class, $globals);
        $globals->invalidateSetting();

        $crawler = $this->home();

        self::assertCount(1, $crawler->filter('.zy-hero--plain'));
        self::assertCount(0, $crawler->filter('.zy-header--overlay'));
        self::assertStringNotContainsString('/assets/images/home/', (string) $this->client->getResponse()->getContent());
    }

    public function testArrowLeadsToTheStartOfTheCatalogue(): void
    {
        HomeHeroImageFixture::apply($this->em);

        $crawler = $this->home();

        $arrow = $crawler->filter('.zy-hero a.zy-hero__next');
        self::assertCount(1, $arrow);
        self::assertSame('#catalogue', $arrow->attr('href'));
        self::assertSame('Voir les produits', trim($arrow->text()));
        self::assertSame('true', $arrow->filter('svg')->attr('aria-hidden'));
        self::assertCount(1, $crawler->filter('section#catalogue > .zy-home__head > .zy-home__intro'), 'L\'ancre est le début du catalogue : l\'intro.');
    }

    public function testFirstPageHasASingleH1AndTheSiteJsonLd(): void
    {
        HomeHeroImageFixture::apply($this->em);

        $crawler = $this->home();

        self::assertCount(1, $crawler->filter('h1'));
        self::assertSame('Produits naturels de bien-être', trim($crawler->filter('h1')->text()));
        self::assertSame(['WebPage', 'WebSite', 'Organization', 'BreadcrumbList'], $this->jsonLdTypes($crawler));
    }

    public function testReassuranceListsTheThreeCommitments(): void
    {
        $crawler = $this->home();

        $items = $crawler->filter('.zy-reassure ul.zy-reassure__list > li');
        self::assertSame(
            [
                ['#icon-truck', 'Livraison en France métropolitaine', '[Délais et frais de livraison]'],
                ['#icon-lock', 'Paiement sécurisé', 'Paiement par carte via Stripe.'],
                ['#icon-package', 'Suivi de colis', 'Suivi de votre commande avec Colissimo.'],
            ],
            $items->each(static fn (Crawler $li): array => [
                $li->filter('svg[aria-hidden="true"] use')->attr('href'),
                trim($li->filter('.zy-reassure__title')->text()),
                trim($li->filter('.zy-reassure__text')->text()),
            ]),
        );
        self::assertSame(1, $crawler->filter('.zy-reassure')->count());
        self::assertGreaterThan(0, $crawler->filter('#catalogue ~ .zy-reassure')->count(), 'Après le catalogue.');
    }

    public function testAboutBlockIsShownWithoutTheLinkWhenThePageIsMissing(): void
    {
        $crawler = $this->home();

        $about = $crawler->filter('section.zy-about[aria-labelledby="home-about-title"]');
        self::assertCount(1, $about);
        self::assertSame('À propos de Ziyada', trim($about->filter('h2#home-about-title')->text()));
        self::assertSame('[Texte de présentation de Ziyada.]', trim($about->filter('.zy-about__text')->text()));
        self::assertCount(0, $about->filter('a'));

        $logo = $about->filter('img.zy-about__logo');
        self::assertSame('/assets/images/brand/ziyada-logo-complet-noir.webp', $logo->attr('src'));
        self::assertSame(['208', '112', 'lazy', ''], [$logo->attr('width'), $logo->attr('height'), $logo->attr('loading'), $logo->attr('alt')]);
        self::assertFileExists(\dirname(__DIR__, 3) . '/public/assets/images/brand/ziyada-logo-complet-noir.webp');
    }

    public function testFollowingPagesKeepTheCategoryBehaviour(): void
    {
        HomeHeroImageFixture::apply($this->em);

        $crawler = $this->client->request('GET', '/?page=2');
        self::assertResponseIsSuccessful();

        foreach (['.zy-header--overlay', '.zy-hero', 'picture', '.zy-reassure', '.zy-about'] as $selector) {
            self::assertCount(0, $crawler->filter($selector), $selector);
        }
        self::assertStringNotContainsString('/assets/images/home/', (string) $this->client->getResponse()->getContent());

        // 1re carte préchargée et prioritaire, comme sur la catégorie.
        $preload = $crawler->filter('head link[rel="preload"][as="image"]');
        self::assertCount(1, $preload);
        self::assertSame('/assets/images/products/produit-17-thumb.webp', $preload->attr('href'));
        $img = $crawler->filter('.zy-card__img');
        self::assertSame('eager', $img->eq(0)->attr('loading'));
        self::assertSame('high', $img->eq(0)->attr('fetchpriority'));

        self::assertCount(1, $crawler->filter('h1'));
        self::assertSame(['CollectionPage', 'BreadcrumbList'], $this->jsonLdTypes($crawler));
    }

    private function home(): Crawler
    {
        $crawler = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private static function landscapeSrcset(string $key): string
    {
        return implode(', ', array_map(
            static fn (int $width): string => sprintf('/assets/images/home/accueil-%s-%d.webp %dw', $key, $width, $width),
            [960, 1280, 1920, 2560],
        ));
    }

    private static function portraitSrcset(string $key): string
    {
        return sprintf('/assets/images/home/accueil-portrait-%1$s-720.webp 720w, /assets/images/home/accueil-portrait-%1$s-1080.webp 1080w', $key);
    }

    private function assertAllCardsAreLazy(Crawler $crawler): void
    {
        $images = $crawler->filter('.zy-card__img');
        self::assertCount(16, $images);
        self::assertSame(array_fill(0, 16, 'lazy'), $images->each(static fn (Crawler $img): string => (string) $img->attr('loading')));
        self::assertCount(0, $crawler->filter('.zy-card__img[fetchpriority]'));
    }

    /**
     * @return list<string>
     */
    private function jsonLdTypes(Crawler $crawler): array
    {
        return $crawler->filter('script[type="application/ld+json"]')->each(static function (Crawler $script): string {
            $data = json_decode($script->text(), true, flags: \JSON_THROW_ON_ERROR);

            return \is_array($data) ? (string) ($data['@type'] ?? '') : '';
        });
    }
}
