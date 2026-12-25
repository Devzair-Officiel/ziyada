<?php

declare(strict_types=1);

namespace App\Tests\Unit\Validator;

use App\Tests\ImageFileFixture;
use App\Validator\HomeHeroUpload;
use App\Validator\HomeHeroUploadValidator;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * Image d'accueil envoyée : type, plafond de mémoire de décodage (lu dans l'en-tête, avant tout
 * décodage), sens et taille minimale jugés après rotation EXIF.
 *
 * @extends ConstraintValidatorTestCase<HomeHeroUploadValidator>
 */
final class HomeHeroUploadValidatorTest extends ConstraintValidatorTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/ziyada-hero-upload-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0o775, true);

        parent::setUp();
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/*') ?: []);
        rmdir($this->directory);

        parent::tearDown();
    }

    protected function createValidator(): HomeHeroUploadValidator
    {
        return new HomeHeroUploadValidator();
    }

    public function testEmptyValueIsIgnored(): void
    {
        $this->validator->validate(null, new HomeHeroUpload());

        $this->assertNoViolation();
    }

    public function testLandscapeOfTheMinimumWidthPasses(): void
    {
        $this->validator->validate($this->declaredJpeg(2560, 1440), new HomeHeroUpload());

        $this->assertNoViolation();
    }

    public function testTwelveMegapixelPhonePhotoPasses(): void
    {
        $this->validator->validate($this->declaredJpeg(4032, 3024), new HomeHeroUpload());

        $this->assertNoViolation();
    }

    public function testNarrowLandscapeIsRefused(): void
    {
        $constraint = new HomeHeroUpload();
        $this->validator->validate($this->declaredJpeg(2400, 1600), $constraint);

        $this->buildViolation($constraint->landscapeTooSmallMessage)
            ->setParameters(['{{ width }}' => '2400', '{{ height }}' => '1600', '{{ min_width }}' => '2560', '{{ min_height }}' => '1920'])
            ->assertRaised();
    }

    public function testPortraitIsRefusedAsLandscape(): void
    {
        $constraint = new HomeHeroUpload();
        $this->validator->validate($this->declaredJpeg(2000, 3000), $constraint);

        $this->buildViolation($constraint->notLandscapeMessage)
            ->setParameters(['{{ width }}' => '2000', '{{ height }}' => '3000', '{{ min_width }}' => '1080', '{{ min_height }}' => '1920'])
            ->assertRaised();
    }

    public function testPhonePortraitStoredAsLandscapeWithExifIsRefusedAsLandscape(): void
    {
        // Fichier 3 000 × 2 000 (paysage), drapeau EXIF 6 : la photo est un portrait 2 000 × 3 000.
        $constraint = new HomeHeroUpload();
        $this->validator->validate($this->declaredJpeg(3000, 2000, 6), $constraint);

        $this->buildViolation($constraint->notLandscapeMessage)
            ->setParameters(['{{ width }}' => '2000', '{{ height }}' => '3000', '{{ min_width }}' => '1080', '{{ min_height }}' => '1920'])
            ->assertRaised();
    }

    public function testSamePhoneFileIsAcceptedAsPortrait(): void
    {
        $this->validator->validate($this->declaredJpeg(3000, 2000, 6), new HomeHeroUpload(orientation: HomeHeroUpload::PORTRAIT));

        $this->assertNoViolation();
    }

    public function testFileStoredAsPortraitWithExifIsALandscape(): void
    {
        // Fichier 1 800 × 2 600 (portrait), EXIF 8 : paysage 2 600 × 1 800, assez large.
        $this->validator->validate($this->declaredJpeg(1800, 2600, 8), new HomeHeroUpload());
        $this->assertNoViolation();
    }

    public function testSmallPortraitIsRefused(): void
    {
        $constraint = new HomeHeroUpload(orientation: HomeHeroUpload::PORTRAIT);
        $this->validator->validate($this->declaredJpeg(1000, 1920), $constraint);

        $this->buildViolation($constraint->portraitTooSmallMessage)
            ->setParameters(['{{ width }}' => '1000', '{{ height }}' => '1920', '{{ min_width }}' => '1080', '{{ min_height }}' => '1920'])
            ->assertRaised();
    }

    public function testLandscapeIsRefusedAsPortrait(): void
    {
        $constraint = new HomeHeroUpload(orientation: HomeHeroUpload::PORTRAIT);
        $this->validator->validate($this->declaredJpeg(3000, 2000), $constraint);

        $this->buildViolation($constraint->notPortraitMessage)
            ->setParameters(['{{ width }}' => '3000', '{{ height }}' => '2000', '{{ min_width }}' => '2560', '{{ min_height }}' => '1920'])
            ->assertRaised();
    }

    public function testImageTooHeavyToDecodeIsRefusedFromItsHeader(): void
    {
        // 30 000 × 20 000 déclarés dans un JPEG de 16 × 16 : jamais décodé (plus de 2 Go sinon).
        $constraint = new HomeHeroUpload();
        $this->validator->validate($this->declaredJpeg(30000, 20000), $constraint);

        $this->buildViolation($constraint->tooManyPixelsMessage)
            ->setParameters(['{{ width }}' => '30000', '{{ height }}' => '20000', '{{ megapixels }}' => '600,0'])
            ->assertRaised();
    }

    public function testPngCeilingIsLowerThanJpeg(): void
    {
        $constraint = new HomeHeroUpload();
        $this->validator->validate($this->write(ImageFileFixture::withDeclaredSize(ImageFileFixture::png(16, 16), 3100, 2067)), $constraint);

        $this->buildViolation($constraint->tooManyPixelsMessage)
            ->setParameters(['{{ width }}' => '3100', '{{ height }}' => '2067', '{{ megapixels }}' => '6,4'])
            ->assertRaised();
    }

    public function testSvgAndFakeJpegAreUnreadable(): void
    {
        $constraint = new HomeHeroUpload();
        $this->validator->validate($this->write('<svg xmlns="http://www.w3.org/2000/svg" width="3000" height="2000"/>'), $constraint);
        $this->validator->validate($this->write("\xFF\xD8\xFF\xE0 pas une image"), $constraint);

        $this->buildViolation($constraint->unreadableMessage)
            ->buildNextViolation($constraint->unreadableMessage)
            ->assertRaised();
    }

    public function testGifIsUnreadable(): void
    {
        $image = imagecreatetruecolor(16, 16);
        ob_start();
        imagegif($image);
        $gif = (string) ob_get_clean();

        $constraint = new HomeHeroUpload();
        $this->validator->validate($this->write($gif), $constraint);

        $this->buildViolation($constraint->unreadableMessage)->assertRaised();
    }

    private function declaredJpeg(int $width, int $height, int $orientation = 1): File
    {
        $jpeg = ImageFileFixture::withDeclaredSize(ImageFileFixture::jpeg(16, 16), $width, $height);

        return $this->write($orientation === 1 ? $jpeg : ImageFileFixture::withOrientation($jpeg, $orientation));
    }

    private function write(string $content): File
    {
        $path = $this->directory . '/' . bin2hex(random_bytes(4));
        file_put_contents($path, $content);

        return new File($path);
    }
}
