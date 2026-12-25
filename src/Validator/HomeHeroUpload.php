<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint;

/**
 * Image envoyée pour le haut de l'accueil : dimensions lues dans les en-têtes du fichier, avant
 * tout décodage (une image trop grande ne doit jamais être décompressée en mémoire), et jugées
 * après rotation EXIF (une photo portrait de téléphone enregistrée en paysage reste un portrait).
 *
 * À placer après une contrainte File qui a déjà vérifié le type MIME et le poids.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class HomeHeroUpload extends Constraint
{
    public const LANDSCAPE = 'landscape';
    public const PORTRAIT = 'portrait';

    /**
     * Plafond de la mémoire de décodage (ImageHeader::decodingBytes()), imposé par la limite de
     * PHP en production (128 Mo) et la marge de 25 % exigée (pic de l'envoi sous 96 Mio, mesuré
     * dans le pire état du worker). En pratique : environ 12 mégapixels pour un JPEG ou un WebP
     * (une photo de téléphone de 12 mégapixels passe), environ 6 pour un PNG.
     * Mesures dans docs/PLAN.md (2026-12-25).
     */
    public const MAX_DECODING_BYTES = 48 * 1024 * 1024;

    public const LANDSCAPE_MIN_WIDTH = 2560;
    public const PORTRAIT_MIN_WIDTH = 1080;
    public const PORTRAIT_MIN_HEIGHT = 1920;

    public string $unreadableMessage = 'Cette image est illisible. Envoyez un fichier JPEG, PNG ou WebP.';
    public string $tooManyPixelsMessage = 'Cette image est trop grande pour être traitée ({{ width }} × {{ height }} px, {{ megapixels }} mégapixels) : environ 12 mégapixels au maximum en JPEG ou WebP, 6 en PNG. Réduisez-la avant l\'envoi.';
    public string $notLandscapeMessage = 'Cette image est en portrait ({{ width }} × {{ height }} px une fois tournée) : il faut une image en paysage, plus large que haute.';
    public string $landscapeTooSmallMessage = 'Cette image fait {{ width }} px de large : il en faut au moins {{ min_width }}.';
    public string $notPortraitMessage = 'Cette image est en paysage ({{ width }} × {{ height }} px une fois tournée) : il faut une image en portrait, plus haute que large.';
    public string $portraitTooSmallMessage = 'Cette image fait {{ width }} × {{ height }} px : il faut au moins {{ min_width }} × {{ min_height }} px.';

    /**
     * @param string[]|null $groups
     */
    #[HasNamedArguments]
    public function __construct(
        public string $orientation = self::LANDSCAPE,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);
    }
}
