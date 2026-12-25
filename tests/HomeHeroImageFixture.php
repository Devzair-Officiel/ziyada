<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\Setting;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Image d'accueil « en place » pour les tests du storefront : renseigne le Setting comme après
 * un envoi par l'admin (clés aléatoires, proportion 3:2). Le gabarit ne lit pas les fichiers :
 * aucun n'est écrit. Le flux complet avec génération est dans HomeHeroAdminTest.
 */
final class HomeHeroImageFixture
{
    /**
     * @return array{string, string} clés de l'image paysage et du portrait
     */
    public static function apply(EntityManagerInterface $em, int $width = 2560, int $height = 1707): array
    {
        $setting = $em->getRepository(Setting::class)->findOneBy([], ['id' => 'ASC']);
        if (!$setting instanceof Setting) {
            throw new \LogicException('Aucun Setting : lancer app:setting:init avant.');
        }

        $key = bin2hex(random_bytes(8));
        $portraitKey = bin2hex(random_bytes(8));
        $setting->replaceHomeHeroImage($key, $width, $height, $portraitKey, false);
        $em->flush();

        return [$key, $portraitKey];
    }
}
