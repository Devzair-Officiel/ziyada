<?php

declare(strict_types=1);

namespace App\Tests;

/**
 * Images de test fabriquées en mémoire (aucun fichier binaire dans le dépôt) : JPEG et PNG
 * dessinés par GD, drapeau d'orientation EXIF, dimensions déclarées falsifiées dans l'en-tête.
 */
final class ImageFileFixture
{
    /**
     * JPEG GD de la taille demandée, fond bleu, coin haut gauche rouge.
     */
    public static function jpeg(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, (int) imagecolorallocate($image, 30, 120, 200));
        $corner = (int) max(8, min($width, $height) / 8);
        imagefilledrectangle($image, 0, 0, $corner, $corner, (int) imagecolorallocate($image, 255, 0, 0));

        return self::encode($image, 'jpeg');
    }

    /**
     * PNG GD de la taille demandée (fond uni).
     */
    public static function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, (int) imagecolorallocate($image, 30, 120, 200));

        return self::encode($image, 'png');
    }

    /**
     * Encode une image GD en JPEG (qualité 90), PNG ou WebP.
     */
    public static function encode(\GdImage $image, string $format): string
    {
        ob_start();
        match ($format) {
            'jpeg' => imagejpeg($image, null, 90),
            'png' => imagepng($image),
            'webp' => imagewebp($image, null, 90),
            default => throw new \InvalidArgumentException($format),
        };

        return (string) ob_get_clean();
    }

    /**
     * Ajoute à un JPEG un segment EXIF minimal portant le drapeau d'orientation (tag 0x0112),
     * comme le fait un téléphone qui enregistre une photo portrait en paysage.
     *
     * @param bool $littleEndian ordre des octets du TIFF (« II », sinon « MM »)
     */
    public static function withOrientation(string $jpeg, int $orientation, bool $littleEndian = false): string
    {
        if (!str_starts_with($jpeg, "\xFF\xD8")) {
            throw new \InvalidArgumentException('Ce n\'est pas un JPEG.');
        }

        [$short, $long, $order] = $littleEndian ? ['v', 'V', 'II'] : ['n', 'N', 'MM'];
        $tiff = $order
            . pack($short, 42)
            . pack($long, 8)                 // IFD0 juste après l'en-tête
            . pack($short, 1)                // une entrée
            . pack($short, 0x0112) . pack($short, 3) . pack($long, 1)
            . pack($short, $orientation) . "\x00\x00"
            . pack($long, 0);                // pas d'IFD suivant
        $payload = "Exif\x00\x00" . $tiff;

        return "\xFF\xD8\xFF\xE1" . pack('n', \strlen($payload) + 2) . $payload . substr($jpeg, 2);
    }

    /**
     * Petit JPEG ou PNG valide dont l'en-tête déclare d'autres dimensions (SOF du JPEG, IHDR du
     * PNG) : getimagesize() les lit, mais le décoder échouerait ou épuiserait la mémoire. Prouve
     * que les dimensions sont jugées avant tout décodage.
     */
    public static function withDeclaredSize(string $image, int $width, int $height): string
    {
        if (str_starts_with($image, "\x89PNG")) {
            // Signature (8) + longueur (4) + « IHDR » (4), puis largeur et hauteur.
            return substr_replace($image, pack('NN', $width, $height), 16, 8);
        }

        $offset = 2;
        while ($offset + 9 < \strlen($image)) {
            $marker = \ord($image[$offset + 1]);
            if ($marker >= 0xC0 && $marker <= 0xC3) {
                // Longueur (2), précision (1), puis hauteur et largeur.
                return substr_replace($image, pack('nn', $height, $width), $offset + 5, 4);
            }
            $offset += 2 + unpack('n', substr($image, $offset + 2, 2))[1];
        }

        throw new \InvalidArgumentException('Segment SOF introuvable.');
    }
}
