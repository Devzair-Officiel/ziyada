<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Setting;
use App\Service\HomeHeroImageGenerator;
use App\Service\HomeHeroImageUpdater;
use App\Tests\ImageFileFixture;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Ordre d'écriture de l'image d'accueil : fichiers neufs, Setting, flush ; anciens fichiers
 * supprimés seulement après un flush réussi, nouveaux supprimés s'il échoue.
 */
final class HomeHeroImageUpdaterTest extends TestCase
{
    private string $root;
    private string $directory;
    private HomeHeroImageGenerator $generator;
    private string $landscape;
    private string $portrait;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/ziyada-hero-upd-' . bin2hex(random_bytes(6));
        $this->directory = $this->root . '/home';
        mkdir($this->root, 0o775, true);
        $this->generator = new HomeHeroImageGenerator($this->directory, new Filesystem());

        $this->landscape = $this->root . '/paysage.jpg';
        file_put_contents($this->landscape, ImageFileFixture::jpeg(2600, 1700));
        $this->portrait = $this->root . '/portrait.jpg';
        file_put_contents($this->portrait, ImageFileFixture::jpeg(1080, 1920));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    public function testFirstUploadCreatesTheVariantsAndAnAutomaticPortrait(): void
    {
        $setting = new Setting();

        self::assertTrue($this->updater(flushes: 1)->update($setting, $this->landscape, null, false, false));

        self::assertTrue($setting->hasHomeHeroImage());
        self::assertSame([2560, 1674], [$setting->getHomeHeroImageWidth(), $setting->getHomeHeroImageHeight()]);
        self::assertFalse($setting->isHomeHeroPortraitCustom());
        self::assertSame($this->filesOf($setting), $this->listDirectory());
    }

    public function testReplacementDeletesTheOldFilesAfterTheFlush(): void
    {
        $setting = new Setting();
        $this->updater(flushes: 1)->update($setting, $this->landscape, $this->portrait, false, false);
        $old = $this->filesOf($setting);
        self::assertTrue($setting->isHomeHeroPortraitCustom());

        $this->updater(flushes: 1)->update($setting, $this->landscape, null, false, false);

        self::assertSame($this->filesOf($setting), $this->listDirectory());
        self::assertSame([], array_intersect($old, $this->listDirectory()));
        self::assertFalse($setting->isHomeHeroPortraitCustom(), 'Nouvelle image sans portrait : recadrage automatique.');
    }

    public function testFailedFlushDeletesTheNewFilesAndKeepsTheOldOnes(): void
    {
        $setting = new Setting();
        $this->updater(flushes: 1)->update($setting, $this->landscape, null, false, false);
        $old = $this->listDirectory();

        try {
            $this->updater(flushes: 1, failing: true)->update($setting, $this->landscape, $this->portrait, false, false);
            self::fail('Exception attendue.');
        } catch (\RuntimeException $e) {
            self::assertSame('Base indisponible.', $e->getMessage());
        }

        self::assertSame($old, $this->listDirectory());
    }

    public function testPortraitAloneReplacesOnlyThePortrait(): void
    {
        $setting = new Setting();
        $this->updater(flushes: 1)->update($setting, $this->landscape, null, false, false);
        $landscapeKey = $setting->getHomeHeroImageKey();
        $oldPortrait = $setting->getHomeHeroPortraitKey();

        self::assertTrue($this->updater(flushes: 1)->update($setting, null, $this->portrait, false, false));

        self::assertSame($landscapeKey, $setting->getHomeHeroImageKey());
        self::assertNotSame($oldPortrait, $setting->getHomeHeroPortraitKey());
        self::assertTrue($setting->isHomeHeroPortraitCustom());
        self::assertSame($this->filesOf($setting), $this->listDirectory());
    }

    public function testBackToAutomaticPortraitCropsTheLargestLandscapeVariant(): void
    {
        $setting = new Setting();
        $this->updater(flushes: 1)->update($setting, $this->landscape, $this->portrait, false, false);
        $landscapeKey = $setting->getHomeHeroImageKey();

        self::assertTrue($this->updater(flushes: 1)->update($setting, null, null, true, false));

        self::assertSame($landscapeKey, $setting->getHomeHeroImageKey());
        self::assertFalse($setting->isHomeHeroPortraitCustom());
        self::assertSame($this->filesOf($setting), $this->listDirectory());
    }

    public function testRemovalEmptiesTheDirectory(): void
    {
        $setting = new Setting();
        $this->updater(flushes: 1)->update($setting, $this->landscape, null, false, false);

        self::assertTrue($this->updater(flushes: 1)->update($setting, null, null, false, true));

        self::assertFalse($setting->hasHomeHeroImage());
        self::assertNull($setting->getHomeHeroImageWidth());
        self::assertSame([], $this->listDirectory());
    }

    public function testNothingToDoDoesNotFlush(): void
    {
        $setting = new Setting();

        self::assertFalse($this->updater(flushes: 0)->update($setting, null, null, false, true), 'Suppression sans image.');
        self::assertFalse($this->updater(flushes: 0)->update($setting, null, null, true, false), 'Recadrage automatique sans image.');
        self::assertFalse($this->updater(flushes: 0)->update($setting, null, $this->portrait, false, false), 'Portrait sans image paysage.');
        self::assertSame([], $this->listDirectory());
    }

    private function updater(int $flushes, bool $failing = false): HomeHeroImageUpdater
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $flush = $em->expects(self::exactly($flushes))->method('flush');
        if ($failing) {
            $flush->willThrowException(new \RuntimeException('Base indisponible.'));
        }

        return new HomeHeroImageUpdater($this->generator, $em, $this->directory);
    }

    /**
     * @return list<string>
     */
    private function filesOf(Setting $setting): array
    {
        $files = [
            ...$this->generator->landscapeFiles((string) $setting->getHomeHeroImageKey()),
            ...$this->generator->portraitFiles((string) $setting->getHomeHeroPortraitKey()),
        ];
        sort($files);

        return $files;
    }

    /**
     * @return list<string>
     */
    private function listDirectory(): array
    {
        $files = array_map(basename(...), glob($this->directory . '/*') ?: []);
        sort($files);

        return $files;
    }
}
