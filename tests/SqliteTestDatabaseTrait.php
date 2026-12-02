<?php

declare(strict_types=1);

namespace App\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

/**
 * Base SQLite dans un fichier temporaire, forcée pour le test (le job PHPUnit de la CI n'a pas de
 * PostgreSQL ; sans elle, DATABASE_URL est vide et Doctrine tente pdo_mysql).
 *
 * useSqliteTestDatabase() avant le démarrage du noyau, createSqliteTestSchema() une fois le
 * conteneur prêt, dropSqliteTestDatabase() dans le tearDown(), après parent::tearDown().
 */
trait SqliteTestDatabaseTrait
{
    private string $sqliteTestDatabaseFile;
    /** @var array<string, mixed> */
    private array $previousDatabaseUrl = [];

    private function useSqliteTestDatabase(): void
    {
        $this->sqliteTestDatabaseFile = (string) tempnam(sys_get_temp_dir(), 'ziyada-test-db-');
        $url = 'sqlite:///'.$this->sqliteTestDatabaseFile;
        $this->previousDatabaseUrl = ['env' => $_ENV['DATABASE_URL'] ?? null, 'server' => $_SERVER['DATABASE_URL'] ?? null];
        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = $url;
    }

    private function createSqliteTestSchema(EntityManagerInterface $em): void
    {
        (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
    }

    private function dropSqliteTestDatabase(): void
    {
        foreach (['env' => '_ENV', 'server' => '_SERVER'] as $key => $global) {
            if (null === $this->previousDatabaseUrl[$key]) {
                unset($GLOBALS[$global]['DATABASE_URL']);
            } else {
                $GLOBALS[$global]['DATABASE_URL'] = $this->previousDatabaseUrl[$key];
            }
        }
        @unlink($this->sqliteTestDatabaseFile);
    }
}
