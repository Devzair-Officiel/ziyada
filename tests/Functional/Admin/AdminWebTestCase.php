<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Base des tests fonctionnels de l'admin.
 *
 * Base SQLite dans un fichier temporaire, forcée pour ces tests (le job PHPUnit de la CI n'a pas
 * de PostgreSQL). Le client garde le même noyau entre les requêtes (disableReboot), comme un
 * worker FrankenPHP.
 *
 * Les dépréciations font échouer les tests (failOnDeprecation) : une classe qui en tolère une
 * le déclare elle-même avec #[IgnoreDeprecations], attribut que PHPUnit ne lit pas sur la
 * classe parente.
 */
abstract class AdminWebTestCase extends WebTestCase
{
    protected KernelBrowser $client;
    protected EntityManagerInterface $em;
    private string $dbFile;
    /** @var array<string, mixed> */
    private array $previousDatabaseUrl = [];

    protected function setUp(): void
    {
        $this->dbFile = (string) tempnam(sys_get_temp_dir(), 'ziyada-admin-worker-');
        $url = 'sqlite:///'.$this->dbFile;
        $this->previousDatabaseUrl = ['env' => $_ENV['DATABASE_URL'] ?? null, 'server' => $_SERVER['DATABASE_URL'] ?? null];
        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = $url;

        $this->client = self::createClient();
        $this->client->disableReboot();

        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        $this->em = $em;
        (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        foreach (['env' => '_ENV', 'server' => '_SERVER'] as $key => $global) {
            if (null === $this->previousDatabaseUrl[$key]) {
                unset($GLOBALS[$global]['DATABASE_URL']);
            } else {
                $GLOBALS[$global]['DATABASE_URL'] = $this->previousDatabaseUrl[$key];
            }
        }
        @unlink($this->dbFile);
    }

    protected function createUser(string $role): User
    {
        $user = (new User())
            ->setEmail(strtolower($role).'@example.test')
            ->setRoles([$role])
            ->setIsVerified(true)
            ->setPassword('inutilise');
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    /**
     * Jeton CSRF valide dans la session du client, sans passer par une page : pour prouver qu'un
     * jeton valide ne suffit pas (rôle insuffisant, autre action) quand la page n'affiche pas le
     * bouton. À appeler après une première requête du client connecté.
     */
    protected function sessionCsrfToken(string $tokenId): string
    {
        $request = $this->client->getRequest();
        /** @var RequestStack $requestStack */
        $requestStack = self::getContainer()->get('request_stack');
        /** @var CsrfTokenManagerInterface $tokenManager */
        $tokenManager = self::getContainer()->get('security.csrf.token_manager');

        $requestStack->push($request);
        try {
            $token = $tokenManager->getToken($tokenId)->getValue();
            $request->getSession()->save();
        } finally {
            $requestStack->pop();
        }

        return $token;
    }

    /**
     * URL construite comme les liens de l'admin (AdminUrlGenerator).
     *
     * @param class-string $controller
     */
    protected function url(string $controller, string $action, ?int $entityId = null): string
    {
        // EasyAdmin 5 lit le tableau de bord et les routes de l'admin dans son cache, rempli au
        // chargement des routes : sans cela, une URL construite avant la première requête, sur un
        // cache vide, n'a pas de tableau de bord. Chargement ici et non dans setUp() : il
        // instancie les contrôleurs CRUD, et les tests remplacent des services dans leur setUp().
        /** @var RouterInterface $router */
        $router = self::getContainer()->get('router');
        $router->getRouteCollection();

        /** @var AdminUrlGenerator $generator */
        $generator = self::getContainer()->get(AdminUrlGenerator::class);
        $generator->setController($controller)->setAction($action);
        if (null !== $entityId) {
            $generator->setEntityId($entityId);
        }

        return $generator->generateUrl();
    }
}
