<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\ProductCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;

/**
 * JS propres à l'admin (admin-tour.js du tableau de bord, admin-char-counter.js des produits) :
 * versionnés par empreinte comme ceux de la vitrine. Les assets d'EasyAdmin gardent les URL de son
 * manifeste (empreinte dans le nom du fichier) : la stratégie de version de l'application ne les
 * touche pas.
 *
 * Réponse 200 de ces fichiers : vérifiée dans une stack (fichiers servis par Caddy, pas par Symfony).
 */
final class AdminJsAssetsTest extends AdminWebTestCase
{
    public function testAdminJsFilesHaveAHashAndEasyAdminAssetsAreUnchanged(): void
    {
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));
        $crawler = $this->client->request('GET', $this->url(ProductCrudController::class, Action::NEW));
        self::assertResponseIsSuccessful();

        $projectDir = (string) self::getContainer()->getParameter('kernel.project_dir');
        $sources = $crawler->filter('script[src]')->each(static fn ($node): string => (string) $node->attr('src'));

        foreach (['assets/js/admin-tour.js', 'assets/js/admin-char-counter.js'] as $file) {
            $expected = '/'.$file.'?v='.substr((string) hash_file('xxh128', $projectDir.'/public/'.$file), 0, 16);
            self::assertContains($expected, $sources, $file);
        }

        /** @var array<string, string> $manifest */
        $manifest = json_decode((string) file_get_contents($projectDir.'/vendor/easycorp/easyadmin-bundle/public/manifest.json'), true, 512, \JSON_THROW_ON_ERROR);
        $easyAdmin = array_values(array_filter(
            [...$sources, ...$crawler->filter('link[rel="stylesheet"][href]')->each(static fn ($node): string => (string) $node->attr('href'))],
            static fn (string $url): bool => str_starts_with($url, '/bundles/easyadmin/'),
        ));
        self::assertNotSame([], $easyAdmin);
        foreach ($easyAdmin as $url) {
            self::assertStringNotContainsString('?', $url, 'Asset EasyAdmin modifié : '.$url);
            self::assertContains(substr($url, \strlen('/bundles/easyadmin/')), $manifest, 'Asset EasyAdmin hors manifeste : '.$url);
        }
    }
}
