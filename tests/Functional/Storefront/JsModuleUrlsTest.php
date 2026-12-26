<?php

declare(strict_types=1);

namespace App\Tests\Functional\Storefront;

use App\Entity\PaymentMethod;
use App\Entity\Product;
use App\Entity\User;
use App\Service\Carrier\ColissimoClient;
use App\Tests\Functional\Admin\AdminWebTestCase;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * URL des JS sur les deux gabarits de la vitrine (base.html.twig : accueil ; checkout.html.twig :
 * caisse) : une seule import map, avant le premier module ; chaque script de /assets/js/ porte
 * l'empreinte de son fichier ; un module chargé par <script> a l'URL de l'import map.
 *
 * Base SQLite : voir AdminWebTestCase. Relevé des imports des modules : JsModuleVersioningTest.
 */
final class JsModuleUrlsTest extends AdminWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $command = new CommandTester((new Application($this->client->getKernel()))->find('app:setting:init'));
        $command->execute([]);
        $command->assertCommandIsSuccessful();
    }

    public function testHomePage(): void
    {
        $crawler = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();

        $this->assertJsUrls($crawler, [
            'assets/js/jquery-3.6.0.min.js',
            'assets/js/popper.min.js',
            'assets/js/scripts.js',
            'assets/js/utils/server-flashes.js',
            'assets/js/main.js',
        ]);
    }

    public function testCheckoutPage(): void
    {
        self::getContainer()->set(
            ColissimoClient::class,
            new ColissimoClient(new MockHttpClient(new MockResponse('', ['error' => 'hôte injoignable (simulé)'])), new NullLogger(), new ArrayAdapter(), 'test', 'test', 'Ziyada'),
        );
        $this->em->persist((new PaymentMethod())->setName('stripe')->setDescription('Stripe (test)')->setTestPublicApiKey('pk_test_factice'));
        $product = (new Product())
            ->setTitle('Savon à la nigelle')
            ->setSlug('savon-nigelle')
            ->setDescription('Description de test.')
            ->setRegularPrice(900)
            ->setStock(10)
            ->setWeightGrams(120)
            ->setIsAvailable(true);
        $this->em->persist($product);
        $customer = (new User())->setEmail('client@example.test')->setRoles(['ROLE_USER'])->setIsVerified(true)->setPassword('inutilise');
        $this->em->persist($customer);
        $this->em->flush();

        $this->client->loginUser($customer);
        $this->client->request('GET', '/cart/add/'.$product->getId().'/1');
        self::assertResponseIsSuccessful();

        $crawler = $this->client->request('GET', '/checkout');
        self::assertResponseIsSuccessful();

        $this->assertJsUrls($crawler, [
            'assets/js/modules/address-autocomplete.js',
            'assets/js/pages/checkout/address.js',
            'assets/js/pages/checkout/stripe.js',
            'assets/js/jquery-3.6.0.min.js',
            'assets/js/popper.min.js',
            'assets/js/waypoints.min.js',
            'assets/js/scripts.js',
            'assets/js/utils/server-flashes.js',
            'assets/js/main.js',
        ]);
    }

    /**
     * @param list<string> $expected fichiers de /assets/js/ chargés par <script>, dans l'ordre de la page
     */
    private function assertJsUrls(Crawler $crawler, array $expected): void
    {
        $html = (string) $this->client->getResponse()->getContent();

        $importMaps = $crawler->filter('script[type="importmap"]');
        self::assertCount(1, $importMaps, 'Une seule import map par page.');
        self::assertCount(1, $crawler->filter('head script[type="importmap"]'));
        $firstModule = strpos($html, 'type="module"');
        self::assertNotFalse($firstModule);
        self::assertLessThan($firstModule, strpos($html, '<script type="importmap">'), 'Import map avant le premier module.');

        /** @var array{imports: array<string, string>} $map */
        $map = json_decode($importMaps->text(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('/assets/js/modules/cart.js', $map['imports']);

        $loaded = [];
        foreach ($crawler->filter('script[src^="/assets/js/"]') as $script) {
            \assert($script instanceof \DOMElement);
            $src = $script->getAttribute('src');
            [$path, $query] = explode('?', $src, 2) + [1 => ''];
            $relative = ltrim($path, '/');
            $loaded[] = $relative;

            self::assertSame('v='.$this->hash($relative), $query, $src);
            if ('module' === $script->getAttribute('type') && isset($map['imports'][$path])) {
                self::assertSame($map['imports'][$path], $src, 'Même URL que l\'import map : '.$path);
            }
        }
        self::assertSame($expected, $loaded);

        foreach ($map['imports'] as $path => $url) {
            self::assertSame($path.'?v='.$this->hash(ltrim($path, '/')), $url);
        }
    }

    private function hash(string $relativePath): string
    {
        $projectDir = (string) self::getContainer()->getParameter('kernel.project_dir');

        return substr((string) hash_file('xxh128', $projectDir.'/public/'.$relativePath), 0, 16);
    }
}
