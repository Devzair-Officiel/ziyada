<?php

declare(strict_types=1);

namespace App\Tests\Functional\Storefront;

use App\Entity\Product;
use App\Entity\Review;
use App\Entity\User;
use App\Enum\ReviewStatus;
use App\Tests\Functional\Admin\AdminWebTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Notes produit en mode worker (FrankenPHP) : le client garde le même noyau entre les requêtes
 * (disableReboot, voir AdminWebTestCase), comme un worker. product_rating() ne doit pas servir à
 * la deuxième requête les notes chargées par la première.
 *
 * product_rating() n'est appelée que par l'ancienne carte (product/display_product.html.twig),
 * incluse par la page de recherche : c'est la page testée ici.
 *
 * Base SQLite et client de AdminWebTestCase ; Setting de base créé par app:setting:init.
 */
final class ProductRatingWorkerTest extends AdminWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $command = new CommandTester((new Application($this->client->getKernel()))->find('app:setting:init'));
        $command->execute([]);
        $command->assertCommandIsSuccessful();
    }

    public function testSecondRequestOnTheSameKernelShowsTheRatingChangedInTheDatabase(): void
    {
        $kernel = $this->client->getKernel();
        $product = $this->createProduct();
        $review = $this->createApprovedReview($product, 'cliente-a@example.test', 4);
        $this->createApprovedReview($product, 'cliente-b@example.test', 4);

        self::assertSame(['Note : 4,0 sur 5', '(2)'], $this->ratingOnSearchPage());

        // La note change en base entre les deux requêtes, sans passer par le noyau.
        $this->em->getConnection()->executeStatement(
            'UPDATE review SET rating = :rating WHERE id = :id',
            ['rating' => 1, 'id' => $review->getId()],
        );

        self::assertSame(['Note : 2,5 sur 5', '(2)'], $this->ratingOnSearchPage(), 'Nouvelle note sur le même noyau.');
        self::assertSame($kernel, $this->client->getKernel(), 'Même noyau pour les deux requêtes.');
    }

    public function testRatingDisappearsWhenTheLastReviewIsNoLongerApproved(): void
    {
        $product = $this->createProduct();
        $review = $this->createApprovedReview($product, 'cliente-a@example.test', 5);

        self::assertSame(['Note : 5,0 sur 5', '(1)'], $this->ratingOnSearchPage());

        $this->em->getConnection()->executeStatement(
            'UPDATE review SET status = :status WHERE id = :id',
            ['status' => ReviewStatus::Rejected->value, 'id' => $review->getId()],
        );

        self::assertNull($this->ratingOnSearchPage(), 'Plus d\'avis approuvé : plus de note affichée.');
    }

    /**
     * @return array{string, string}|null libellé de la note et nombre d'avis, null sans note
     */
    private function ratingOnSearchPage(): ?array
    {
        $crawler = $this->client->request('GET', '/product/search?term=nigelle');
        self::assertResponseIsSuccessful();

        $rating = $crawler->filter('.nide-card__rating');
        if ($rating->count() === 0) {
            return null;
        }
        self::assertCount(1, $rating);

        return [(string) $rating->attr('aria-label'), trim($rating->filter('.nide-card__rating-count')->text())];
    }

    private function createProduct(): Product
    {
        $product = (new Product())
            ->setTitle('Huile de nigelle')
            ->setSlug('huile-de-nigelle')
            ->setDescription('Description de test.')
            ->setRegularPrice(1290)
            ->setStock(10)
            ->setIsAvailable(true);
        $this->em->persist($product);
        $this->em->flush();

        return $product;
    }

    private function createApprovedReview(Product $product, string $email, int $rating): Review
    {
        $user = (new User())
            ->setEmail($email)
            ->setRoles(['ROLE_USER'])
            ->setIsVerified(true)
            ->setPassword('inutilise');
        $review = (new Review())
            ->setProduct($product)
            ->setUser($user)
            ->setRating($rating)
            ->setStatus(ReviewStatus::Approved);
        $this->em->persist($user);
        $this->em->persist($review);
        $this->em->flush();

        return $review;
    }
}
