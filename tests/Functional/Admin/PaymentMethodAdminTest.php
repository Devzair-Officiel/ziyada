<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\PaymentMethodCrudController;
use App\Entity\Media;
use App\Entity\PaymentMethod;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Pages de l'admin des moyens de paiement : la fiche utilise des onglets, et EasyAdmin refuse
 * (erreur 500) un champ placé avant le premier onglet. Le champ « id » est donc limité à la liste.
 *
 * Base SQLite : voir AdminWebTestCase.
 */
final class PaymentMethodAdminTest extends AdminWebTestCase
{
    /** @return iterable<string, array{string}> */
    public static function pages(): iterable
    {
        yield 'liste' => [Action::INDEX];
        yield 'fiche' => [Action::DETAIL];
        yield 'modification' => [Action::EDIT];
    }

    #[DataProvider('pages')]
    public function testPageRenders(string $action): void
    {
        $paymentMethod = (new PaymentMethod())
            ->setName('stripe')
            ->setDescription('Carte bancaire')
            ->setMediaPayment(new Media());
        $this->em->persist($paymentMethod);
        $this->em->flush();

        $this->client->loginUser($this->createUser('ROLE_ADMIN'));
        $entityId = Action::INDEX === $action ? null : (int) $paymentMethod->getId();
        $this->client->request('GET', $this->url(PaymentMethodCrudController::class, $action, $entityId));

        self::assertResponseIsSuccessful();
        if (Action::EDIT === $action) {
            self::assertInputValueSame('PaymentMethod[name]', 'stripe');
        } else {
            self::assertSelectorTextContains('body', 'stripe');
        }
    }
}
