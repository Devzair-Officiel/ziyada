<?php

declare(strict_types=1);

namespace App\Tests\Unit\Command;

use App\Command\DemoCatalogCommand;
use App\Service\MediaFileManager;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * app:demo:catalog refuse de tourner hors dev et test, même si le service était enregistré
 * (#[When] le limite déjà à ces environnements) : aucune lecture ni écriture en base.
 */
final class DemoCatalogCommandTest extends TestCase
{
    /** @return iterable<string, array{string, list<string>}> */
    public static function forbiddenRuns(): iterable
    {
        foreach (['prod', 'staging'] as $environment) {
            yield $environment.' création' => [$environment, []];
            yield $environment.' purge' => [$environment, ['--purge']];
        }
    }

    /** @param list<string> $options */
    #[DataProvider('forbiddenRuns')]
    public function testRefusedOutsideDevAndTest(string $environment, array $options): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method(self::anything());
        $mediaFileManager = new MediaFileManager(new Filesystem(), ...array_fill(0, 8, sys_get_temp_dir().'/ziyada-demo-inutilise'), slugger: new AsciiSlugger());

        $tester = new CommandTester(new DemoCatalogCommand($em, $mediaFileManager, $this->createStub(ValidatorInterface::class), $environment));
        $tester->execute(array_fill_keys($options, true));

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('réservée au développement', $tester->getDisplay());
        self::assertStringContainsString($environment, $tester->getDisplay());
    }
}
