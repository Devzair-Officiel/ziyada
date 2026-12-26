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
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Taux de TVA en mode worker (FrankenPHP) : le client garde le même noyau entre les requêtes
 * (disableReboot, voir AdminWebTestCase), comme un worker. Un taux changé en base doit
 * s'appliquer dès la requête suivante, au panier comme au brouillon de commande de la caisse.
 *
 * Panier : 2 × 1 200 centimes TTC, sans transporteur en base (frais de port nuls).
 * 2 400 TTC donnent 2 000 HT + 400 de TVA à 20 %, 2 182 HT + 218 de TVA à 10 %.
 *
 * Base SQLite et client de AdminWebTestCase ; Setting de base créé par app:setting:init.
 * Colissimo est simulé et injoignable, Stripe n'est pas appelé (clé publique factice).
 */
final class CartTaxRateWorkerTest extends AdminWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $command = new CommandTester((new Application($this->client->getKernel()))->find('app:setting:init'));
        $command->execute([]);
        $command->assertCommandIsSuccessful();

        $httpClient = new MockHttpClient(new MockResponse('', ['error' => 'hôte injoignable (simulé)']));
        self::getContainer()->set(
            ColissimoClient::class,
            new ColissimoClient($httpClient, new NullLogger(), new ArrayAdapter(), 'test', 'test', 'Ziyada'),
        );

        $stripe = (new PaymentMethod())
            ->setName('stripe')
            ->setDescription('Stripe (test)')
            ->setTestPublicApiKey('pk_test_factice');
        $this->em->persist($stripe);
        $this->em->flush();
    }

    public function testCartUsesTheTaxRateChangedBetweenTwoRequests(): void
    {
        $kernel = $this->client->getKernel();
        $this->setTaxRate(20);
        $this->addProductToCart();

        self::assertSame(['ttc' => 2400, 'ht' => 2000, 'tva' => 400], $this->cartTotals());

        // Le taux change en base entre les deux requêtes, sans passer par le noyau.
        $this->setTaxRate(10);

        self::assertSame(['ttc' => 2400, 'ht' => 2182, 'tva' => 218], $this->cartTotals(), 'Nouveau taux sur le même noyau.');
        self::assertSame($kernel, $this->client->getKernel(), 'Même noyau pour les deux requêtes.');
    }

    public function testCheckoutDraftOrderStoresTheTaxRateChangedBetweenTwoRequests(): void
    {
        $kernel = $this->client->getKernel();
        $this->setTaxRate(20);
        $this->client->loginUser($this->createCustomer());
        $this->addProductToCart();

        $this->client->request('GET', '/checkout');
        self::assertResponseIsSuccessful();
        $draft = $this->draftOrder();
        self::assertSame(['ht' => 2000, 'tva' => 400, 'ttc' => 2400], $draft['totals']);
        self::assertSame([['tva' => 400, 'ttc' => 2400]], $draft['lines']);

        $this->setTaxRate(10);

        // Le même brouillon est repris et recalculé avec le nouveau taux ; le TTC ne bouge pas.
        $this->client->request('GET', '/checkout');
        self::assertResponseIsSuccessful();
        $recalculated = $this->draftOrder();
        self::assertSame($draft['id'], $recalculated['id'], 'Même brouillon de commande.');
        self::assertSame(['ht' => 2182, 'tva' => 218, 'ttc' => 2400], $recalculated['totals'], 'Nouveau taux sur le même noyau.');
        self::assertSame([['tva' => 218, 'ttc' => 2400]], $recalculated['lines']);
        self::assertSame($kernel, $this->client->getKernel(), 'Même noyau pour les deux requêtes.');
    }

    private function setTaxRate(int $ratePercent): void
    {
        $updated = $this->em->getConnection()->executeStatement(
            'UPDATE setting SET taxe_rate = :rate',
            ['rate' => $ratePercent],
        );
        self::assertSame(1, $updated, 'Un seul Setting en base.');

        // Le Setting créé par app:setting:init ne reste pas dans l'EntityManager du test :
        // la requête suivante le lit en base, comme un worker qui vient de démarrer.
        $this->em->clear();
    }

    private function addProductToCart(): void
    {
        $product = (new Product())
            ->setTitle('Huile de nigelle')
            ->setSlug('huile-de-nigelle')
            ->setDescription('Description de test.')
            ->setRegularPrice(1200)
            ->setStock(10)
            ->setWeightGrams(250)
            ->setIsAvailable(true);
        $this->em->persist($product);
        $this->em->flush();

        $this->client->request('GET', '/cart/add/'.$product->getId().'/2');
        self::assertResponseIsSuccessful();
    }

    /**
     * @return array{ttc: int, ht: int, tva: int}
     */
    private function cartTotals(): array
    {
        $this->client->request('GET', '/cart/get');
        self::assertResponseIsSuccessful();

        /** @var array{sub_total: int, sub_total_ht: int, taxe: int} $cart */
        $cart = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        return ['ttc' => $cart['sub_total'], 'ht' => $cart['sub_total_ht'], 'tva' => $cart['taxe']];
    }

    /**
     * Brouillon de commande lu directement en base, hors de l'EntityManager.
     *
     * @return array{id: int, totals: array{ht: int, tva: int, ttc: int}, lines: list<array{tva: int, ttc: int}>}
     */
    private function draftOrder(): array
    {
        $connection = $this->em->getConnection();
        $orders = $connection->fetchAllAssociative(
            'SELECT id, items_total_ht_cents, tax_amount_cents, order_total_ttc_cents FROM "order"',
        );
        self::assertCount(1, $orders, 'Un seul brouillon de commande.');
        $order = $orders[0];

        $lines = $connection->fetchAllAssociative(
            'SELECT tax_amount_cents, line_total_cents FROM order_details WHERE my_order_id = :id ORDER BY id',
            ['id' => $order['id']],
        );

        return [
            'id' => (int) $order['id'],
            'totals' => [
                'ht' => (int) $order['items_total_ht_cents'],
                'tva' => (int) $order['tax_amount_cents'],
                'ttc' => (int) $order['order_total_ttc_cents'],
            ],
            'lines' => array_map(
                static fn (array $line): array => ['tva' => (int) $line['tax_amount_cents'], 'ttc' => (int) $line['line_total_cents']],
                $lines,
            ),
        ];
    }

    private function createCustomer(): User
    {
        $user = (new User())
            ->setEmail('client@example.test')
            ->setRoles(['ROLE_USER'])
            ->setIsVerified(true)
            ->setPassword('inutilise');
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }
}
