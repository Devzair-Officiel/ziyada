<?php

declare(strict_types=1);

namespace App\Tests\Functional\Storefront;

use App\Entity\Category;
use App\Tests\Functional\Admin\AdminWebTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;

/**
 * Site indexable (SITE_INDEXABLE=true, comme la prod publique) : le sitemap et le canonical de la
 * page catégorie suivent la route app_category, en /categorie/{slug} sur APP_BASE_URL ; robots.txt
 * bloque les routes JSON du panier visées par le « + » des cartes.
 *
 * Les variables sont posées avant le démarrage du noyau et restaurées ensuite ; les hôtes de
 * confiance, statiques dans Request, sont remis à zéro pour les tests suivants.
 */
final class CategorySeoIndexableTest extends AdminWebTestCase
{
    private const ENV = [
        'SITE_INDEXABLE' => '1',
        'APP_BASE_URL' => 'https://ziyada.fr',
        'TRUSTED_HOSTS' => '^ziyada\.fr$',
    ];

    /** @var array<string, array{env: mixed, server: mixed}> */
    private array $previousEnv = [];

    protected function setUp(): void
    {
        foreach (self::ENV as $name => $value) {
            $this->previousEnv[$name] = ['env' => $_ENV[$name] ?? null, 'server' => $_SERVER[$name] ?? null];
            $_ENV[$name] = $_SERVER[$name] = $value;
        }

        parent::setUp();

        $this->client->setServerParameters(['HTTP_HOST' => 'ziyada.fr', 'HTTPS' => 'on']);
        $command = new CommandTester((new Application($this->client->getKernel()))->find('app:setting:init'));
        $command->execute([]);
        $command->assertCommandIsSuccessful();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        Request::setTrustedHosts([]);
        foreach ($this->previousEnv as $name => $previous) {
            foreach (['env' => '_ENV', 'server' => '_SERVER'] as $key => $global) {
                if (null === $previous[$key]) {
                    unset($GLOBALS[$global][$name]);
                } else {
                    $GLOBALS[$global][$name] = $previous[$key];
                }
            }
        }
    }

    public function testCanonicalPointsToCategorieSlug(): void
    {
        $this->createCategory('Huiles', 'huiles');

        $crawler = $this->client->request('GET', '/categorie/huiles');

        self::assertResponseIsSuccessful();
        self::assertSame('https://ziyada.fr/categorie/huiles', $crawler->filter('link[rel="canonical"]')->attr('href'));
        self::assertSame('index,follow', $crawler->filter('meta[name="robots"]')->attr('content'));
    }

    public function testSitemapListsCategoriesAtCategorieSlug(): void
    {
        $this->createCategory('Huiles', 'huiles');
        $this->createCategory('Savons', 'savons', noindex: true);

        $this->client->request('GET', '/sitemap.xml');

        self::assertResponseIsSuccessful();
        $xml = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('<loc>https://ziyada.fr/categorie/huiles</loc>', $xml);
        self::assertStringNotContainsString('/categorie/savons', $xml, 'Catégorie en noindex absente du sitemap.');
        self::assertStringNotContainsString('/category/', $xml);
    }

    public function testRobotsTxtBlocksCartJsonRoutesButNotTheCartPage(): void
    {
        $this->client->request('GET', '/robots.txt');

        self::assertResponseIsSuccessful();
        $lines = explode("\n", (string) $this->client->getResponse()->getContent());
        self::assertContains('Disallow: /cart/', $lines, 'Routes JSON du panier (lien « + » des cartes) bloquées.');
        self::assertNotContains('Disallow: /cart', $lines, 'La page HTML /cart reste accessible.');
    }

    private function createCategory(string $title, string $slug, bool $noindex = false): Category
    {
        $category = (new Category())->setTitle($title)->setSlug($slug);
        $category->setSeoNoindex($noindex);
        $this->em->persist($category);
        $this->em->flush();

        return $category;
    }
}
