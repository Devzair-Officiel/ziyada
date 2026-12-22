<?php

declare(strict_types=1);

namespace App\Tests\Functional\Storefront;

use App\Entity\Media;
use App\Entity\PaymentMethod;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\MediaType;
use App\Service\Carrier\ColissimoClient;
use App\Tests\Functional\Admin\AdminWebTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Vignette des articles de la caisse : première image du produit, sinon image de repli.
 * Non-régression : un produit sans image faisait répondre /checkout en 500
 * (item.product.image[0] sur une liste vide), une vidéo en tête donnait une vignette cassée.
 *
 * Base SQLite et client de AdminWebTestCase, réutilisés hors de l'admin. Colissimo est simulé
 * et injoignable : la caisse se passe du jeton du widget.
 */
final class CheckoutItemImageTest extends AdminWebTestCase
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

    /**
     * @param list<array{MediaType, ?string, ?string}> $medias type, fichier, URL de vidéo
     */
    #[DataProvider('mediaCases')]
    public function testItemThumbnail(array $medias, string $expectedSrc, string $expectedAlt): void
    {
        $product = $this->createProduct($medias);
        $this->client->loginUser($this->createCustomer());

        $this->client->request('GET', '/cart/add/'.$product->getId().'/2');
        self::assertResponseIsSuccessful();

        $crawler = $this->client->request('GET', '/checkout');
        self::assertResponseIsSuccessful();

        $item = $crawler->filter('.nide-checkout__items .nide-checkout__item');
        self::assertCount(1, $item);
        $img = $item->filter('.nide-checkout__item-img-wrap img.nide-checkout__item-img');
        self::assertCount(1, $img);
        self::assertSame($expectedSrc, $img->attr('src'));
        self::assertSame($expectedAlt, $img->attr('alt'));
        self::assertSame('52', $img->attr('width'));
        self::assertSame('52', $img->attr('height'));
        self::assertSame('2', trim($item->filter('.nide-checkout__item-img-wrap .nide-checkout__item-qty')->text()));
    }

    /**
     * @return iterable<string, array{list<array{MediaType, ?string, ?string}>, string, string}>
     */
    public static function mediaCases(): iterable
    {
        $image = [MediaType::Image, 'savon-nigelle.jpg', null];
        $embed = [MediaType::Video, null, 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'];
        $upload = [MediaType::Video, 'savon-nigelle.mp4', null];

        yield 'image : vignette habituelle' => [[$image], '/assets/images/products/savon-nigelle-thumb.webp', 'Savon à la nigelle'];
        yield 'aucune média : image de repli' => [[], '/assets/images/placeholder.png', ''];
        yield 'vidéos seulement : image de repli' => [[$embed, $upload], '/assets/images/placeholder.png', ''];
        yield 'vidéo puis image : vignette de l\'image' => [[$embed, $image], '/assets/images/products/savon-nigelle-thumb.webp', 'Savon à la nigelle'];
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

    /**
     * @param list<array{MediaType, ?string, ?string}> $medias
     */
    private function createProduct(array $medias): Product
    {
        $product = (new Product())
            ->setTitle('Savon à la nigelle')
            ->setSlug('savon-nigelle')
            ->setDescription('Description de test.')
            ->setRegularPrice(900)
            ->setStock(10)
            ->setWeightGrams(120)
            ->setIsAvailable(true);
        foreach ($medias as $position => [$type, $filename, $videoUrl]) {
            $product->addMedia(
                (new Media())
                    ->setType($type)
                    ->setFilename($filename)
                    ->setVideoUrl($videoUrl)
                    ->setAlt($type === MediaType::Image ? 'Savon à la nigelle' : null)
                    ->setPosition($position),
            );
        }
        $this->em->persist($product);
        $this->em->flush();

        return $product;
    }
}
