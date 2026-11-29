<?php

declare(strict_types=1);

namespace App\Tests\Unit\Command;

use App\Command\InitSettingCommand;
use App\Entity\Media;
use App\Entity\Setting;
use App\Repository\CategoryRepository;
use App\Repository\PageRepository;
use App\Repository\ProductRepository;
use App\Repository\SettingRepository;
use App\Storefront\StorefrontGlobalsProvider;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Tests unitaires pour InitSettingCommand (app:setting:init).
 *
 * Ce que l'on teste :
 *  - aucun Setting : un seul persist (Setting neutre + Media du logo), un flush, cache invalidé
 *  - Setting existant : aucun persist ni flush, ligne inchangée, cache conservé
 */
class InitSettingCommandTest extends TestCase
{
    private const CACHED_KEY = 'test.setting.cached';

    private TagAwareAdapter $cache;

    protected function setUp(): void
    {
        // Cache en mémoire avec une entrée taguée « setting » : témoin de l'invalidation
        $this->cache = new TagAwareAdapter(new ArrayAdapter());
        $this->cache->get(self::CACHED_KEY, static function (ItemInterface $item): string {
            $item->tag([StorefrontGlobalsProvider::TAG_SETTING]);

            return 'repli';
        });
    }

    public function testCreatesNeutralSettingWhenNoneExists(): void
    {
        $repo = $this->createStub(SettingRepository::class);
        $repo->method('findOneBy')->willReturn(null);

        $persisted = null;
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())
            ->method('persist')
            ->with($this->isInstanceOf(Setting::class))
            ->willReturnCallback(static function (object $entity) use (&$persisted): void {
                $persisted = $entity;
            });
        $em->expects($this->once())->method('flush');

        $tester = $this->runCommand($repo, $em);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertStringContainsString('Setting créé', $tester->getDisplay());

        $this->assertInstanceOf(Setting::class, $persisted);
        $this->assertSame('Ziyada', $persisted->getWebsiteName());
        $this->assertSame('EUR', $persisted->getCurrency());
        $this->assertNull($persisted->getTaxeRate());
        $this->assertSame('', $persisted->getDescription());
        $this->assertSame('', $persisted->getStreet());
        $this->assertSame('', $persisted->getCity());
        $this->assertSame('', $persisted->getCodePostal());
        $this->assertSame('', $persisted->getState());
        $this->assertSame('', $persisted->getPhone());
        $this->assertNull($persisted->getEmail());
        $this->assertNull($persisted->getEmailNoReply());
        $this->assertNull($persisted->getOwnerName());
        $this->assertNull($persisted->getSiret());
        $this->assertNull($persisted->getLegalMentions());

        // Media du logo rattaché des deux côtés (persisté par cascade)
        $media = $persisted->getLogoMedia();
        $this->assertInstanceOf(Media::class, $media);
        $this->assertSame($persisted, $media->getSetting());
        $this->assertNull($media->getFilename());

        $this->assertFalse($this->cache->hasItem(self::CACHED_KEY), 'Le cache « setting » doit être invalidé.');
    }

    public function testDoesNothingWhenSettingExists(): void
    {
        $existing = (new Setting())
            ->setWebsiteName('Nom saisi en admin')
            ->setDescription('Description saisie')
            ->setCurrency('EUR')
            ->setTaxeRate(20)
            ->setStreet('1 rue Exemple')
            ->setCity('Ville')
            ->setCodePostal('00000')
            ->setState('Région')
            ->setPhone('0000000000');
        $before = clone $existing;

        $repo = $this->createStub(SettingRepository::class);
        $repo->method('findOneBy')->willReturn($existing);
        $repo->method('count')->willReturn(1);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('persist');
        $em->expects($this->never())->method('flush');

        $tester = $this->runCommand($repo, $em);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertStringContainsString('aucune modification', $tester->getDisplay());
        $this->assertStringNotContainsString('un seul est attendu', $tester->getDisplay());
        $this->assertEquals($before, $existing);
        $this->assertTrue($this->cache->hasItem(self::CACHED_KEY), 'Le cache ne doit pas être touché.');
    }

    private function runCommand(SettingRepository $repo, EntityManagerInterface $em): CommandTester
    {
        $globals = new StorefrontGlobalsProvider(
            $repo,
            $this->createStub(PageRepository::class),
            $this->createStub(CategoryRepository::class),
            $this->createStub(ProductRepository::class),
            $this->cache,
        );

        $tester = new CommandTester(new InitSettingCommand($repo, $em, $globals));
        $tester->execute([]);

        return $tester;
    }
}
