<?php

declare(strict_types=1);

namespace App\Service\Image;

/**
 * Lit le drapeau d'orientation EXIF (tag 0x0112 de l'IFD0) d'un JPEG, sans décoder l'image
 * et sans l'extension PHP exif (absente de l'image Docker du projet).
 *
 * Un téléphone enregistre souvent une photo portrait en paysage avec ce drapeau : le navigateur
 * l'affiche tournée, il faut donc raisonner sur les dimensions après rotation.
 *
 * Valeurs : 1 = normale ; 2 à 8 = retournement ou rotation ; 5 à 8 inversent largeur et hauteur.
 * Tout fichier qui n'est pas un JPEG, sans EXIF ou mal formé, renvoie 1.
 */
final class JpegOrientationReader
{
    private const ORIENTATION_TAG = 0x0112;

    public function read(string $path): int
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return 1;
        }

        try {
            return $this->readFromStream($handle);
        } finally {
            fclose($handle);
        }
    }

    public static function swapsAxes(int $orientation): bool
    {
        return $orientation >= 5 && $orientation <= 8;
    }

    /**
     * @param resource $handle
     */
    private function readFromStream($handle): int
    {
        if (fread($handle, 2) !== "\xFF\xD8") {
            return 1;
        }

        // Parcours des segments jusqu'au premier APP1 « Exif » ; arrêt au début des données (SOS).
        while (!feof($handle)) {
            $marker = fread($handle, 2);
            if ($marker === false || \strlen($marker) !== 2 || $marker[0] !== "\xFF") {
                return 1;
            }

            $type = \ord($marker[1]);
            if ($type === 0xD8 || ($type >= 0xD0 && $type <= 0xD7) || $type === 0x01) {
                continue; // marqueurs sans longueur
            }
            if ($type === 0xDA || $type === 0xD9) {
                return 1; // début des données ou fin d'image : pas d'EXIF avant
            }

            $lengthBytes = fread($handle, 2);
            if ($lengthBytes === false || \strlen($lengthBytes) !== 2) {
                return 1;
            }
            $length = unpack('n', $lengthBytes)[1] - 2;
            if ($length < 0) {
                return 1;
            }

            if ($type === 0xE1 && $length >= 14) {
                $segment = fread($handle, $length);
                if ($segment === false || \strlen($segment) !== $length) {
                    return 1;
                }
                if (str_starts_with($segment, "Exif\x00\x00")) {
                    return $this->orientationFromTiff(substr($segment, 6));
                }
                continue;
            }

            if ($length > 0 && fseek($handle, $length, \SEEK_CUR) !== 0) {
                return 1;
            }
        }

        return 1;
    }

    private function orientationFromTiff(string $tiff): int
    {
        $byteOrder = substr($tiff, 0, 2);
        if ($byteOrder === 'II') {
            $short = 'v';
            $long = 'V';
        } elseif ($byteOrder === 'MM') {
            $short = 'n';
            $long = 'N';
        } else {
            return 1;
        }

        if (\strlen($tiff) < 8 || unpack($short, $tiff, 2)[1] !== 42) {
            return 1;
        }

        $ifdOffset = unpack($long, $tiff, 4)[1];
        if ($ifdOffset + 2 > \strlen($tiff)) {
            return 1;
        }

        $entries = unpack($short, $tiff, $ifdOffset)[1];
        for ($i = 0; $i < $entries; ++$i) {
            $entry = $ifdOffset + 2 + $i * 12;
            if ($entry + 12 > \strlen($tiff)) {
                return 1;
            }
            if (unpack($short, $tiff, $entry)[1] !== self::ORIENTATION_TAG) {
                continue;
            }
            // Type SHORT (3), une valeur, rangée dans les 2 premiers octets du champ valeur.
            if (unpack($short, $tiff, $entry + 2)[1] !== 3) {
                return 1;
            }
            $value = unpack($short, $tiff, $entry + 8)[1];

            return $value >= 1 && $value <= 8 ? $value : 1;
        }

        return 1;
    }
}
