<?php

declare(strict_types=1);

namespace App\Validator;

use App\Service\Image\ImageHeader;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class HomeHeroUploadValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof HomeHeroUpload) {
            throw new UnexpectedTypeException($constraint, HomeHeroUpload::class);
        }

        if ($value === null || $value === '') {
            return;
        }

        $path = $value instanceof \SplFileInfo ? $value->getPathname() : (\is_string($value) ? $value : null);
        $header = $path !== null ? ImageHeader::read($path) : null;
        if ($header === null || !\in_array($header->type, [\IMAGETYPE_JPEG, \IMAGETYPE_PNG, \IMAGETYPE_WEBP], true)) {
            $this->context->buildViolation($constraint->unreadableMessage)->addViolation();

            return;
        }

        $width = $header->width();
        $height = $header->height();

        if ($header->decodingBytes() > HomeHeroUpload::MAX_DECODING_BYTES) {
            $this->context->buildViolation($constraint->tooManyPixelsMessage)
                ->setParameter('{{ width }}', (string) $width)
                ->setParameter('{{ height }}', (string) $height)
                ->setParameter('{{ megapixels }}', number_format($header->pixels() / 1_000_000, 1, ',', ''))
                ->addViolation();

            return;
        }

        if ($constraint->orientation === HomeHeroUpload::LANDSCAPE) {
            if ($width <= $height) {
                $this->violation($constraint->notLandscapeMessage, $width, $height);
            } elseif ($width < HomeHeroUpload::LANDSCAPE_MIN_WIDTH) {
                $this->violation($constraint->landscapeTooSmallMessage, $width, $height);
            }

            return;
        }

        if ($height <= $width) {
            $this->violation($constraint->notPortraitMessage, $width, $height);
        } elseif ($width < HomeHeroUpload::PORTRAIT_MIN_WIDTH || $height < HomeHeroUpload::PORTRAIT_MIN_HEIGHT) {
            $this->violation($constraint->portraitTooSmallMessage, $width, $height);
        }
    }

    private function violation(string $message, int $width, int $height): void
    {
        $this->context->buildViolation($message)
            ->setParameter('{{ width }}', (string) $width)
            ->setParameter('{{ height }}', (string) $height)
            ->setParameter('{{ min_width }}', (string) ($height > $width ? HomeHeroUpload::PORTRAIT_MIN_WIDTH : HomeHeroUpload::LANDSCAPE_MIN_WIDTH))
            ->setParameter('{{ min_height }}', (string) HomeHeroUpload::PORTRAIT_MIN_HEIGHT)
            ->addViolation();
    }
}
