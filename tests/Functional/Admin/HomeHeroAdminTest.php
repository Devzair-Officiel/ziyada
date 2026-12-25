<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Setting;
use App\Tests\ImageFileFixture;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Page d'admin « Haut de l'accueil » : droits, CSRF, refus des fichiers non conformes, et flux
 * complet envoi → remplacement → suppression vu depuis l'accueil, sur le même noyau (comme un
 * worker FrankenPHP : aucun redémarrage entre les requêtes).
 *
 * Les variantes sont écrites dans le dossier des tests (app.home_hero_dir), sous des noms à clé
 * aléatoire ; les fichiers envoyés sont dans un dossier temporaire à nom aléatoire. Après chaque
 * test, le dossier des variantes ne contient que les fichiers désignés par le Setting (aucun
 * orphelin), puis il est vidé et vérifié vide.
 */
final class HomeHeroAdminTest extends AdminWebTestCase
{
    private const URL = '/admin/home-hero';

    private string $heroDirectory;
    private string $uploads;
    private bool $loggedIn = false;

    protected function setUp(): void
    {
        parent::setUp();

        $command = new CommandTester((new Application($this->client->getKernel()))->find('app:setting:init'));
        $command->execute([]);
        $command->assertCommandIsSuccessful();

        $directory = self::getContainer()->getParameter('app.home_hero_dir');
        self::assertIsString($directory);
        $this->heroDirectory = $directory;
        self::assertSame([], $this->heroFiles(), 'Dossier des variantes vide au départ.');

        $this->uploads = sys_get_temp_dir() . '/ziyada-hero-admin-' . bin2hex(random_bytes(6));
        mkdir($this->uploads, 0o775, true);
    }

    protected function tearDown(): void
    {
        $orphans = [];
        $left = [];
        try {
            $orphans = array_values(array_diff($this->heroFiles(), $this->expectedFiles()));
        } finally {
            // Nettoyage et arrêt du noyau même si le relevé échoue : sinon les tests suivants
            // ne peuvent plus créer de client.
            array_map(unlink(...), glob($this->heroDirectory . '/*') ?: []);
            $left = $this->heroFiles();
            if (is_dir($this->heroDirectory)) {
                rmdir($this->heroDirectory);
            }
            array_map(unlink(...), glob($this->uploads . '/*') ?: []);
            rmdir($this->uploads);

            parent::tearDown();
        }

        self::assertSame([], $orphans, 'Fichiers orphelins dans le dossier des variantes.');
        self::assertSame([], $left);
    }

    public function testAnonymousIsSentToTheLoginPage(): void
    {
        $this->client->request('GET', self::URL);

        self::assertResponseRedirects();
        self::assertStringContainsString('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testOperatorIsRefusedEvenWithAValidToken(): void
    {
        $this->client->loginUser($this->createUser('ROLE_OPERATOR'));
        $this->client->request('GET', self::URL);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', self::URL, ['home_hero' => ['_token' => $this->sessionCsrfToken('admin_home_hero')]], ['home_hero' => ['landscape' => $this->upload(ImageFileFixture::jpeg(3000, 2000))]]);
        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->setting()->hasHomeHeroImage());
    }

    public function testAdminSeesTheFormWithItsHelp(): void
    {
        $crawler = $this->openAsAdmin();

        self::assertSame('Haut de l\'accueil', trim($crawler->filter('h1.title')->text()));
        $help = $crawler->filter('body')->text();
        self::assertStringContainsString('Aucune image', $help);
        self::assertStringContainsString('environ 37 % de la largeur', $help);
        self::assertStringContainsString('moins de 1920 px de haut', $help);
        self::assertStringContainsString('gardez votre original de votre côté', $help);
        self::assertCount(1, $crawler->filter('input[type="file"][name="home_hero[landscape]"][accept="image/jpeg,image/png,image/webp"]'));
        self::assertCount(1, $crawler->filter('input[type="file"][name="home_hero[portrait]"]'));
        self::assertCount(0, $crawler->filter('input[name="home_hero[remove]"], input[name="home_hero[autoPortrait]"]'), 'Rien à supprimer.');
        self::assertCount(1, $crawler->filter('input[name="home_hero[_token]"]'));
    }

    public function testPostWithoutAValidCsrfTokenChangesNothing(): void
    {
        $this->openAsAdmin();

        foreach ([[], ['_token' => 'faux']] as $fields) {
            $this->client->request('POST', self::URL, ['home_hero' => $fields], ['home_hero' => ['landscape' => $this->upload(ImageFileFixture::jpeg(3000, 2000))]]);

            self::assertResponseStatusCodeSame(422);
            self::assertFalse($this->setting()->hasHomeHeroImage());
            self::assertSame([], $this->heroFiles());
        }
    }

    public function testGetDoesNotChangeAnything(): void
    {
        $this->submit(['landscape' => ImageFileFixture::jpeg(3000, 2000)]);
        $files = $this->heroFiles();

        $this->client->request('GET', self::URL, ['home_hero' => ['remove' => '1', '_token' => $this->sessionCsrfToken('admin_home_hero')]]);

        self::assertResponseIsSuccessful();
        self::assertTrue($this->setting()->hasHomeHeroImage());
        self::assertSame($files, $this->heroFiles());
    }

    public function testReplacementIsVisibleOnTheHomePageWithoutRestartAndRemovalRestoresIt(): void
    {
        // Envoi : 3 000 × 2 000, portrait recadré automatiquement.
        $this->submit(['landscape' => ImageFileFixture::jpeg(3000, 2000)]);
        self::assertSelectorTextContains('#flash-messages', 'Haut de l\'accueil mis à jour.');
        $first = $this->setting();
        $firstKey = (string) $first->getHomeHeroImageKey();
        self::assertSame([2560, 1707], [$first->getHomeHeroImageWidth(), $first->getHomeHeroImageHeight()]);
        self::assertFalse($first->isHomeHeroPortraitCustom());
        self::assertSame($this->expectedFiles(), $this->heroFiles());

        $home = $this->client->request('GET', '/');
        self::assertSame("/assets/images/home/accueil-{$firstKey}-2560.webp", $home->filter('.zy-hero__img')->attr('src'));
        self::assertCount(1, $home->filter('.zy-header--overlay'));

        // L'admin montre l'image actuelle.
        $admin = $this->client->request('GET', self::URL);
        self::assertSame("/assets/images/home/accueil-{$firstKey}-960.webp", $admin->filter('figure img')->first()->attr('src'));
        self::assertStringContainsString('recadré automatiquement', $admin->filter('body')->text());

        // Remplacement, avec un portrait envoyé à part : nouvelles URL sur l'accueil, anciens fichiers supprimés.
        $this->submit(['landscape' => ImageFileFixture::jpeg(2800, 1400), 'portrait' => ImageFileFixture::jpeg(1080, 1920)]);
        $second = $this->setting();
        $secondKey = (string) $second->getHomeHeroImageKey();
        self::assertNotSame($firstKey, $secondKey);
        self::assertSame([2560, 1280], [$second->getHomeHeroImageWidth(), $second->getHomeHeroImageHeight()]);
        self::assertTrue($second->isHomeHeroPortraitCustom());
        self::assertSame($this->expectedFiles(), $this->heroFiles());

        $home = $this->client->request('GET', '/');
        $img = $home->filter('.zy-hero__img');
        self::assertSame("/assets/images/home/accueil-{$secondKey}-2560.webp", $img->attr('src'));
        self::assertSame(['2560', '1280'], [$img->attr('width'), $img->attr('height')]);
        self::assertStringNotContainsString($firstKey, (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString('accueil-portrait-' . $second->getHomeHeroPortraitKey() . '-1080.webp', (string) $home->filter('.zy-hero__media source')->attr('srcset'));

        // Retour au recadrage automatique : seul le portrait change.
        $this->submit(['autoPortrait' => true]);
        self::assertSame($secondKey, $this->setting()->getHomeHeroImageKey());
        self::assertFalse($this->setting()->isHomeHeroPortraitCustom());
        self::assertSame($this->expectedFiles(), $this->heroFiles());

        // Suppression : accueil sans image, dossier vide.
        $this->submit(['remove' => true]);
        self::assertFalse($this->setting()->hasHomeHeroImage());
        self::assertSame([], $this->heroFiles());
        $home = $this->client->request('GET', '/');
        self::assertCount(1, $home->filter('.zy-hero--plain'));
        self::assertStringNotContainsString('/assets/images/home/', (string) $this->client->getResponse()->getContent());
    }

    public function testPhonePortraitWithExifFlagIsRefusedAsLandscape(): void
    {
        // Fichier 3 000 × 2 000 (paysage), drapeau EXIF 6 : c'est un portrait.
        $crawler = $this->submit(['landscape' => ImageFileFixture::withOrientation(ImageFileFixture::jpeg(3000, 2000), 6)], expectRedirect: false);

        self::assertStringContainsString('Cette image est en portrait (2000 × 3000 px une fois tournée)', $this->errors($crawler));
        $this->assertNothingChanged();
    }

    public function testNonConformingFilesAreRefused(): void
    {
        $cases = [
            'SVG' => ['<svg xmlns="http://www.w3.org/2000/svg" width="3000" height="2000"/>', 'n\'est pas une image JPEG, PNG ou WebP'],
            'faux JPEG' => ["\xFF\xD8\xFF\xE0" . str_repeat('x', 2048), 'illisible'],
            'trop petite' => [ImageFileFixture::jpeg(2000, 1200), 'il en faut au moins 2560'],
            'portrait' => [ImageFileFixture::jpeg(2000, 3000), 'Cette image est en portrait'],
            'trop de pixels' => [ImageFileFixture::withDeclaredSize(ImageFileFixture::jpeg(16, 16), 6000, 4000), 'trop grande pour être traitée (6000 × 4000 px, 24,0 mégapixels)'],
            'trop lourde' => [ImageFileFixture::jpeg(64, 64) . str_repeat("\0", 16 * 1024 * 1024), 'au maximum'],
        ];

        foreach ($cases as $label => [$content, $message]) {
            $crawler = $this->submit(['landscape' => $content], expectRedirect: false);

            self::assertStringContainsString($message, $this->errors($crawler), $label);
            $this->assertNothingChanged();
        }
    }

    public function testInvalidCombinationsAreRefused(): void
    {
        $crawler = $this->submit(['portrait' => ImageFileFixture::jpeg(1080, 1920)], expectRedirect: false);
        self::assertStringContainsString('Envoyez d\'abord l\'image paysage', $this->errors($crawler));
        $this->assertNothingChanged();

        $this->submit(['landscape' => ImageFileFixture::jpeg(3000, 2000), 'portrait' => ImageFileFixture::jpeg(1080, 1920)]);
        $key = $this->setting()->getHomeHeroImageKey();

        $crawler = $this->submit(['remove' => true, 'landscape' => ImageFileFixture::jpeg(3000, 2000)], expectRedirect: false);
        self::assertStringContainsString('Pour supprimer l\'image, décochez les autres choix', $this->errors($crawler));

        $crawler = $this->submit(['autoPortrait' => true, 'portrait' => ImageFileFixture::jpeg(1080, 1920)], expectRedirect: false);
        self::assertStringContainsString('Envoyez un portrait ou revenez au recadrage automatique', $this->errors($crawler));

        self::assertSame($key, $this->setting()->getHomeHeroImageKey());
        self::assertSame($this->expectedFiles(), $this->heroFiles());
    }

    public function testEmptySubmissionChangesNothing(): void
    {
        $this->submit([]);

        self::assertSelectorTextContains('#flash-messages', 'Aucun changement');
        $this->assertNothingChanged();
    }

    private function openAsAdmin(): Crawler
    {
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));
        $this->loggedIn = true;
        $crawler = $this->client->request('GET', self::URL);
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * Messages d'erreur du formulaire (pas les aides, qui citent aussi les formats).
     */
    private function errors(Crawler $crawler): string
    {
        return implode(' | ', $crawler->filter('.invalid-feedback, .form-error-message, .alert-danger')->each(static fn (Crawler $node): string => trim($node->text())));
    }

    /**
     * Soumet le formulaire de la page comme un navigateur (jeton CSRF compris).
     *
     * @param array<string, string|bool> $fields fichiers (contenu binaire) ou cases à cocher
     */
    private function submit(array $fields, bool $expectRedirect = true): Crawler
    {
        if (!$this->loggedIn) {
            $this->openAsAdmin();
        }
        $crawler = $this->client->request('GET', self::URL);
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Enregistrer')->form();
        foreach ($fields as $name => $value) {
            if (\is_bool($value)) {
                $value ? $form['home_hero[' . $name . ']']->tick() : $form['home_hero[' . $name . ']']->untick();
            } else {
                $form['home_hero[' . $name . ']']->upload($this->write($value));
            }
        }
        $crawler = $this->client->submit($form);

        if (!$expectRedirect) {
            self::assertResponseStatusCodeSame(422);

            return $crawler;
        }
        self::assertResponseRedirects(self::URL);

        return $this->client->followRedirect();
    }

    private function upload(string $content): UploadedFile
    {
        return new UploadedFile($this->write($content), 'image.jpg', null, null, true);
    }

    private function write(string $content): string
    {
        $path = $this->uploads . '/' . bin2hex(random_bytes(4)) . '.jpg';
        file_put_contents($path, $content);

        return $path;
    }

    private function setting(): Setting
    {
        $this->em->clear();
        $setting = $this->em->getRepository(Setting::class)->findOneBy([], ['id' => 'ASC']);
        self::assertInstanceOf(Setting::class, $setting);

        return $setting;
    }

    private function assertNothingChanged(): void
    {
        self::assertSame($this->expectedFiles(), $this->heroFiles());
    }

    /**
     * Fichiers que le Setting désigne.
     *
     * @return list<string>
     */
    private function expectedFiles(): array
    {
        $setting = $this->setting();
        if (!$setting->hasHomeHeroImage()) {
            return [];
        }
        $files = [];
        foreach ([960, 1280, 1920, 2560] as $width) {
            $files[] = sprintf('accueil-%s-%d.webp', $setting->getHomeHeroImageKey(), $width);
        }
        foreach ([720, 1080] as $width) {
            $files[] = sprintf('accueil-portrait-%s-%d.webp', $setting->getHomeHeroPortraitKey(), $width);
        }
        sort($files);

        return $files;
    }

    /**
     * @return list<string>
     */
    private function heroFiles(): array
    {
        $files = array_map(basename(...), glob($this->heroDirectory . '/*') ?: []);
        sort($files);

        return $files;
    }
}
