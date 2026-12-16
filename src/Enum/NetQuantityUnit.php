<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Unité de la contenance d'un produit (Product::netQuantity) : ce que contient l'emballage,
 * distinct du poids d'expédition (Product::weightGrams).
 *
 * TranslatableInterface : EasyAdmin affiche label() dans le formulaire, l'index et le détail.
 */
enum NetQuantityUnit: string implements TranslatableInterface
{
    case Ml = 'ml';
    case G = 'g';
    case Gelules = 'gelules';
    case Capsules = 'capsules';
    case Gummies = 'gummies';

    public function label(): string
    {
        return match ($this) {
            self::Ml => 'ml',
            self::G => 'g',
            self::Gelules => 'gélules',
            self::Capsules => 'capsules',
            self::Gummies => 'gummies',
        };
    }

    /**
     * Contenance lisible, accordée en nombre : « 100 ml », « 1 gélule », « 60 gélules ».
     */
    public function format(int $quantity): string
    {
        $unit = match ($this) {
            self::Ml, self::G => $this->label(),
            self::Gelules => $quantity > 1 ? 'gélules' : 'gélule',
            self::Capsules => $quantity > 1 ? 'capsules' : 'capsule',
            self::Gummies => $quantity > 1 ? 'gummies' : 'gummy',
        };

        return sprintf('%d %s', $quantity, $unit);
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->label();
    }
}
