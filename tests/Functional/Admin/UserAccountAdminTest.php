<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\SettingCrudController;
use App\Controller\Admin\UserCrudController;
use App\Entity\Carrier;
use App\Entity\Invoice;
use App\Entity\Order;
use App\Entity\User;
use App\Enum\CarrierType;
use App\Enum\FulfillmentStatus;
use App\Enum\PaymentStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Comptes et rôles de l'admin : écran « Utilisateurs » (réservé au super administrateur),
 * commande app:create-user et lien « Mon compte » de l'en-tête.
 *
 * Un super administrateur ne se crée que par la commande : l'écran ne lui retire jamais son rôle
 * et ne supprime pas son compte ; personne ne supprime son propre compte, ni un compte qui a des
 * commandes. Contrôles côté serveur, prouvés par des POST forgés avec un jeton CSRF valide.
 *
 * Base SQLite et dépréciation linkToCrud ignorée : voir AdminWebTestCase.
 */
#[IgnoreDeprecations('MenuItem::linkToCrud\\(\\)')]
final class UserAccountAdminTest extends AdminWebTestCase
{
    use DashboardMetricsCacheTrait;

    private const SUPER_ADMIN_ROLES = ['ROLE_SUPER_ADMIN', 'ROLE_ADMIN', 'ROLE_USER'];

    protected function tearDown(): void
    {
        $this->clearDashboardMetrics();

        parent::tearDown();
    }

    /**
     * Sa propre fiche puis celle d'un autre super administrateur : enregistrées telles quelles,
     * puis avec un rôle « client » forgé. Les rôles ne bougent pas et la session reste ouverte
     * (Symfony déconnecte un utilisateur dont les rôles changent).
     */
    public function testSavingASuperAdminRecordKeepsItsRoles(): void
    {
        $me = $this->createUser('ROLE_SUPER_ADMIN');
        $other = $this->createAccount('autre-super-admin@example.test', self::SUPER_ADMIN_ROLES);
        $this->client->loginUser($me);

        foreach (['sa propre fiche' => $me, 'un autre super admin' => $other] as $label => $account) {
            $id = (int) $account->getId();
            $rolesBefore = $this->storedRoles($id);

            [$uri, $values] = $this->editForm($id);
            $disabledRolesFields = $this->client->getCrawler()->filter('select[name="User[roles][]"][disabled]')->count();
            $this->client->request('POST', $uri, $values);
            self::assertResponseRedirects(null, 302, sprintf('Enregistrement tel quel (%s).', $label));
            self::assertSame($rolesBefore, $this->storedRoles($id), sprintf('Rôles intacts (%s).', $label));
            self::assertSame(1, $disabledRolesFields, sprintf('Rôles désactivés (%s).', $label));
            self::assertArrayNotHasKey('roles', $values['User'], 'Un champ désactivé n\'est pas envoyé par le navigateur.');

            [$uri, $values] = $this->editForm($id);
            $values['User']['roles'] = ['ROLE_USER'];
            $this->client->request('POST', $uri, $values);
            self::assertResponseRedirects(null, 302, sprintf('Rôle forgé ignoré (%s).', $label));
            self::assertSame($rolesBefore, $this->storedRoles($id), sprintf('Rôles intacts malgré le POST forgé (%s).', $label));
        }

        $this->client->request('GET', $this->url(UserCrudController::class, Action::INDEX));
        self::assertResponseIsSuccessful('Toujours connecté en super administrateur.');
    }

    public function testForgedSuperAdminRoleIsRejected(): void
    {
        $customer = $this->createAccount('client@example.test', ['ROLE_USER']);
        $this->client->loginUser($this->createUser('ROLE_SUPER_ADMIN'));

        [$uri, $values] = $this->editForm((int) $customer->getId());
        $values['User']['roles'] = ['ROLE_SUPER_ADMIN'];
        $this->client->request('POST', $uri, $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['ROLE_USER'], $this->storedRoles((int) $customer->getId()));
    }

    /**
     * Le champ à choix multiples fusionne la saisie dans les rôles d'origine en gardant les clés :
     * retirer « Administrateur » d'un compte [ROLE_ADMIN, ROLE_USER] donnait {"1":"ROLE_USER"}.
     */
    public function testRolesAreStoredAsAListAfterAnEdit(): void
    {
        $admin = $this->createAccount('ancien-admin@example.test', ['ROLE_ADMIN', 'ROLE_USER']);
        $this->client->loginUser($this->createUser('ROLE_SUPER_ADMIN'));

        [$uri, $values] = $this->editForm((int) $admin->getId());
        $values['User']['roles'] = ['ROLE_USER'];
        $this->client->request('POST', $uri, $values);

        self::assertResponseRedirects();
        self::assertSame('["ROLE_USER"]', $this->rawRoles((int) $admin->getId()));
    }

    /** @return iterable<string, array{bool}> */
    public static function protectedAccounts(): iterable
    {
        yield 'un autre super admin' => [false];
        yield 'son propre compte' => [true];
    }

    #[DataProvider('protectedAccounts')]
    public function testDeletingAProtectedAccountIsForbidden(bool $self): void
    {
        $me = $this->createUser('ROLE_SUPER_ADMIN');
        $target = $self ? $me : $this->createAccount('autre-super-admin@example.test', self::SUPER_ADMIN_ROLES);
        $id = (int) $target->getId();
        $this->client->loginUser($me);
        $this->client->request('GET', $this->url(UserCrudController::class, Action::DETAIL, $id));
        self::assertResponseIsSuccessful();

        $this->client->request('POST', $this->url(UserCrudController::class, Action::DELETE, $id), [
            'token' => $this->sessionCsrfToken('ea-delete'),
        ]);
        $status = $this->client->getResponse()->getStatusCode();

        self::assertTrue($this->accountExists($id), 'Le compte existe toujours.');
        self::assertSame(403, $status);

        $crawler = $this->client->request('GET', $this->url(UserCrudController::class, Action::INDEX));
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter(sprintf('tr[data-id="%d"]', $id)));
        self::assertCount(0, $crawler->filter(sprintf('tr[data-id="%d"] .action-delete', $id)), 'Pas de bouton « Supprimer ».');
    }

    /**
     * Le voter ne refuse que les comptes protégés : le bouton « Supprimer » reste sur la ligne
     * d'un client, et la suppression par l'écran (lien et jeton de la page) fonctionne.
     */
    public function testCustomerWithoutOrdersIsDeletedFromTheList(): void
    {
        $customer = $this->createAccount('client@example.test', ['ROLE_USER']);
        $id = (int) $customer->getId();
        $this->client->loginUser($this->createUser('ROLE_SUPER_ADMIN'));

        [$deleteUrl, $token] = $this->deleteButton($id);
        $this->client->request('POST', $deleteUrl, ['token' => $token]);

        self::assertResponseRedirects();
        self::assertFalse($this->accountExists($id));
    }

    public function testCustomerWithOrdersIsNotDeleted(): void
    {
        $customer = $this->createAccount('client@example.test', ['ROLE_USER']);
        $id = (int) $customer->getId();
        [$orderId, $invoiceId] = $this->createOrderWithInvoice($customer);
        $this->client->loginUser($this->createUser('ROLE_SUPER_ADMIN'));

        [$deleteUrl, $token] = $this->deleteButton($id);
        $this->client->request('POST', $deleteUrl, ['token' => $token]);

        self::assertTrue($this->accountExists($id), 'Le compte existe toujours.');
        $this->em->clear();
        self::assertNotNull($this->em->find(Order::class, $orderId), 'La commande existe toujours.');
        self::assertNotNull($this->em->find(Invoice::class, $invoiceId), 'La facture existe toujours.');
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Le compte client@example.test a des commandes : il ne peut pas être supprimé');
    }

    /** Suppression groupée désactivée : refusée, même pour des clients ordinaires sans commande. */
    public function testBatchDeleteIsDisabled(): void
    {
        $first = (int) $this->createAccount('client-1@example.test', ['ROLE_USER'])->getId();
        $second = (int) $this->createAccount('client-2@example.test', ['ROLE_USER'])->getId();
        $this->client->loginUser($this->createUser('ROLE_SUPER_ADMIN'));
        $indexUrl = $this->url(UserCrudController::class, Action::INDEX);
        $crawler = $this->client->request('GET', $indexUrl);
        self::assertResponseIsSuccessful();
        $batchDeleteButtons = $crawler->filter('[data-action-name="'.Action::BATCH_DELETE.'"]')->count();

        $this->client->request('POST', $this->url(UserCrudController::class, Action::BATCH_DELETE), [
            'batchActionName' => Action::BATCH_DELETE,
            'entityFqcn' => User::class,
            'batchActionUrl' => $indexUrl,
            'batchActionCsrfToken' => $this->sessionCsrfToken('ea-batch-action-'.Action::BATCH_DELETE.'-'.User::class),
            'batchActionEntityIds' => [$first, $second],
        ]);
        $status = $this->client->getResponse()->getStatusCode();

        self::assertTrue($this->accountExists($first));
        self::assertTrue($this->accountExists($second));
        self::assertSame(403, $status);
        self::assertSame(0, $batchDeleteButtons, 'Pas d\'action groupée « Supprimer ».');
    }

    public function testOperatorCreatedFromTheScreenEntersTheAdmin(): void
    {
        $this->client->loginUser($this->createUser('ROLE_SUPER_ADMIN'));

        $this->submitNewUser('operateur@example.test', 'motdepasse', ['ROLE_OPERATOR']);

        self::assertResponseRedirects();
        $operator = $this->findAccount('operateur@example.test');
        self::assertSame('["ROLE_OPERATOR"]', $this->rawRoles((int) $operator->getId()));
        $this->assertOperatorAccess($operator);
    }

    /** @return iterable<string, array{string, int}> */
    public static function staffPasswords(): iterable
    {
        yield '7 caractères' => ['motdepa', 422];
        yield '7 caractères accentués (14 octets)' => ['ééééééé', 422];
        yield '8 caractères' => ['motdepas', 302];
    }

    #[DataProvider('staffPasswords')]
    public function testPasswordLengthOnCreation(string $password, int $expectedStatus): void
    {
        $this->client->loginUser($this->createUser('ROLE_SUPER_ADMIN'));

        $this->submitNewUser('nouveau@example.test', $password, ['ROLE_OPERATOR']);

        self::assertResponseStatusCodeSame($expectedStatus);
        self::assertSame(302 === $expectedStatus, null !== $this->em->getRepository(User::class)->findOneBy(['email' => 'nouveau@example.test']));
    }

    #[DataProvider('staffPasswords')]
    public function testPasswordLengthOnEdit(string $password, int $expectedStatus): void
    {
        $account = $this->createAccount('operateur@example.test', ['ROLE_OPERATOR']);
        $this->client->loginUser($this->createUser('ROLE_SUPER_ADMIN'));

        [$uri, $values] = $this->editForm((int) $account->getId());
        $values['User']['plainPassword'] = ['first' => $password, 'second' => $password];
        $this->client->request('POST', $uri, $values);

        self::assertResponseStatusCodeSame($expectedStatus);
        $this->em->clear();
        $stored = $this->em->find(User::class, (int) $account->getId());
        self::assertInstanceOf(User::class, $stored);
        self::assertSame(302 === $expectedStatus, 'inutilise' !== $stored->getPassword(), 'Mot de passe changé seulement s\'il est accepté.');
    }

    /** @return iterable<string, array{string}> */
    public static function nonSuperAdminStaff(): iterable
    {
        yield 'opérateur' => ['ROLE_OPERATOR'];
        yield 'admin' => ['ROLE_ADMIN'];
    }

    #[DataProvider('nonSuperAdminStaff')]
    public function testUsersScreenIsForbiddenBelowSuperAdmin(string $role): void
    {
        $this->client->loginUser($this->createUser($role));

        $this->client->request('GET', $this->url(UserCrudController::class, Action::INDEX));

        self::assertResponseStatusCodeSame(403);
    }

    public function testCreateUserCommandCreatesAnOperator(): void
    {
        $tester = $this->createUserCommand();
        $tester->setInputs(['operateur@example.test', 'motdepas', 'motdepas', 'Opérateur', '']);

        self::assertSame(0, $tester->execute([]), $tester->getDisplay());
        self::assertStringContainsString('Utilisateur créé avec succès : operateur@example.test (Opérateur)', $tester->getDisplay());
        $operator = $this->findAccount('operateur@example.test');
        self::assertSame('["ROLE_OPERATOR","ROLE_USER"]', $this->rawRoles((int) $operator->getId()));
        $this->assertOperatorAccess($operator);
    }

    /**
     * Le mot de passe est demandé de nouveau tant qu'il est refusé : 7 caractères accentués
     * (14 octets) d'abord, puis 7 caractères, puis 8 caractères, acceptés. Rôle par défaut :
     * client.
     */
    public function testCreateUserCommandRejectsShortPasswords(): void
    {
        $tester = $this->createUserCommand();
        $tester->setInputs(['client@example.test', 'ééééééé', 'motdepa', 'motdepas', 'motdepas', '', '']);

        self::assertSame(0, $tester->execute([]), $tester->getDisplay());
        self::assertSame(2, substr_count($tester->getDisplay(), 'Le mot de passe doit contenir au moins 8 caractères.'), $tester->getDisplay());
        self::assertSame('["ROLE_USER"]', $this->rawRoles((int) $this->findAccount('client@example.test')->getId()));
    }

    /** @return iterable<string, array{string, string}> */
    public static function accountLinks(): iterable
    {
        yield 'client' => ['ROLE_USER', '/account'];
        yield 'opérateur' => ['ROLE_OPERATOR', '/admin'];
        yield 'admin' => ['ROLE_ADMIN', '/admin'];
        yield 'super admin' => ['ROLE_SUPER_ADMIN', '/admin'];
    }

    #[DataProvider('accountLinks')]
    public function testAccountLinkInTheHeader(string $role, string $expectedHref): void
    {
        $this->client->loginUser($this->createUser($role));

        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSame($expectedHref, $crawler->filter('a[aria-label="Mon compte"]')->attr('href'));
    }

    private function createUserCommand(): CommandTester
    {
        return new CommandTester((new Application($this->client->getKernel()))->find('app:create-user'));
    }

    /** Un opérateur entre dans l'admin, mais pas dans les écrans du super administrateur. */
    private function assertOperatorAccess(User $operator): void
    {
        $this->cacheDashboardMetrics();
        $this->client->loginUser($operator);

        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful('Tableau de bord');
        $this->client->request('GET', $this->url(UserCrudController::class, Action::INDEX));
        self::assertResponseStatusCodeSame(403, 'Utilisateurs');
        $this->client->request('GET', $this->url(SettingCrudController::class, Action::INDEX));
        self::assertResponseStatusCodeSame(403, 'Réglages');
    }

    /**
     * Formulaire d'édition tel que le navigateur l'envoie (champs désactivés exclus), avec le
     * bouton « Enregistrer et revenir ».
     *
     * @return array{string, array<string, mixed>}
     */
    private function editForm(int $id): array
    {
        $crawler = $this->client->request('GET', $this->url(UserCrudController::class, Action::EDIT, $id));
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="User"]')->form();
        $values = $form->getPhpValues();
        $values['ea'] = ['newForm' => ['btn' => Action::SAVE_AND_RETURN]];

        return [$form->getUri(), $values];
    }

    /** @param list<string> $roles */
    private function submitNewUser(string $email, string $password, array $roles): void
    {
        $crawler = $this->client->request('GET', $this->url(UserCrudController::class, Action::NEW));
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="User"]')->form();
        $values = $form->getPhpValues();
        $values['User'] = array_merge($values['User'], [
            'email' => $email,
            'firstname' => 'Camille',
            'lastname' => 'Test',
            'phone' => '0102030405',
            'plainPassword' => ['first' => $password, 'second' => $password],
            'roles' => $roles,
        ]);
        $values['ea'] = ['newForm' => ['btn' => Action::SAVE_AND_RETURN]];

        $this->client->request('POST', $form->getUri(), $values);
    }

    /**
     * Lien du bouton « Supprimer » d'une ligne de la liste et jeton du formulaire de confirmation
     * de la page, comme les envoie le navigateur.
     *
     * @return array{string, string}
     */
    private function deleteButton(int $id): array
    {
        $crawler = $this->client->request('GET', $this->url(UserCrudController::class, Action::INDEX));
        self::assertResponseIsSuccessful();
        $button = $crawler->filter(sprintf('tr[data-id="%d"] .action-delete', $id));
        self::assertCount(1, $button, 'Bouton « Supprimer » sur la ligne du client.');

        return [
            (string) ($button->attr('formaction') ?? $button->attr('href')),
            (string) $crawler->filter('#action-confirmation-form input[name="token"]')->attr('value'),
        ];
    }

    /** @param list<string> $roles */
    private function createAccount(string $email, array $roles): User
    {
        $user = (new User())
            ->setEmail($email)
            ->setRoles($roles)
            ->setIsVerified(true)
            ->setPassword('inutilise');
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    /** @return array{int, int} identifiants de la commande et de sa facture */
    private function createOrderWithInvoice(User $customer): array
    {
        $carrier = (new Carrier())->setName('Colissimo')->setPrice(490)->setType(CarrierType::Colissimo);
        $order = (new Order())
            ->setUser($customer)
            ->setCarrier($carrier)
            ->setCarrierNameSnapshot('Colissimo')
            ->setShippingAddress("Jeanne Test\n1 rue de l'Essai\n75001 Paris")
            ->setPaymentStatus(PaymentStatus::Paye)
            ->setFulfillmentStatus(FulfillmentStatus::Preparation);
        $invoice = (new Invoice())->setInvoiceNumber('F-TEST-0001')->setCustomerOrder($order);
        $this->em->persist($carrier);
        $this->em->persist($order);
        $this->em->persist($invoice);
        $this->em->flush();

        return [(int) $order->getId(), (int) $invoice->getId()];
    }

    private function findAccount(string $email): User
    {
        $this->em->clear();
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }

    private function accountExists(int $id): bool
    {
        return false !== $this->em->getConnection()->fetchOne('SELECT id FROM "user" WHERE id = ?', [$id]);
    }

    /** @return list<string> rôles enregistrés, relus en base */
    private function storedRoles(int $id): array
    {
        $roles = json_decode($this->rawRoles($id), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($roles);

        return array_values($roles);
    }

    /** JSON réellement enregistré dans la colonne roles. */
    private function rawRoles(int $id): string
    {
        $raw = $this->em->getConnection()->fetchOne('SELECT roles FROM "user" WHERE id = ?', [$id]);
        self::assertIsString($raw);

        return $raw;
    }
}
