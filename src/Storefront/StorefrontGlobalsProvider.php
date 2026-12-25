<?php

namespace App\Storefront;

use App\Repository\CategoryRepository;
use App\Repository\PageRepository;
use App\Repository\SettingRepository;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * Fournit les données globales du storefront (réglages, catégories du menu, pages liées par le
 * pied de page et par l'accueil)
 * sous forme de tableaux scalaires, avec cache taggable.
 *
 * Objectifs :
 * - éviter l'utilisation de la session pour des données publiques
 * - éviter le cache d'entités Doctrine (zéro entité en cache)
 * - centraliser les données du layout (header/footer)
 * - invalider automatiquement le cache lors des modifications en admin
 */
final class StorefrontGlobalsProvider
{
    public const TAG_GLOBALS    = 'storefront.globals';
    public const TAG_SETTING    = 'storefront.setting';
    public const TAG_PAGES      = 'storefront.pages';
    public const TAG_CATEGORIES = 'storefront.categories';

    // Clé versionnée : incrémenter la version si la structure change
    private const CACHE_KEY = 'storefront.globals.v12';

    /**
     * Pages liées par le pied de page, chacune affichée seulement si elle existe (décision du 2026-12-22).
     */
    public const FOOTER_PAGE_SLUGS = [
        'livraison-et-retours',
        'conditions-generales-de-vente',
        'mentions-legales',
        'politique-de-confidentialite',
    ];

    /**
     * Page liée par le bloc « À propos de Ziyada » de l'accueil, seulement si elle existe (décision du 2026-12-23).
     */
    public const ABOUT_PAGE_SLUG = 'a-propos';

    public function __construct(
        private readonly SettingRepository $settings,
        private readonly PageRepository $pages,
        private readonly CategoryRepository $categories,
        private readonly TagAwareCacheInterface $cacheStorefront,
    ) {}

    /**
     * @return array{
     *     globalSetting: array<string, mixed>,
     *     globalCategories: list<array{title: string, slug: string}>,
     *     globalFooterPageSlugs: list<string>,
     *     globalAboutPageExists: bool,
     * }
     */
    public function getGlobals(): array
    {
        return $this->cacheStorefront->get(self::CACHE_KEY, function (ItemInterface $item): array {
            $item->expiresAfter(3600);

            $item->tag([
                self::TAG_GLOBALS,
                self::TAG_SETTING,
                self::TAG_PAGES,
                self::TAG_CATEGORIES,
            ]);

            // Une seule requête pour toutes les pages liées.
            $pageSlugs = $this->pages->findExistingSlugs([...self::FOOTER_PAGE_SLUGS, self::ABOUT_PAGE_SLUG]);

            return [
                'globalSetting'         => $this->settings->findOneForLayout() ?? $this->defaultSetting(),
                'globalCategories'      => $this->categories->findForLayout(),
                'globalFooterPageSlugs' => array_values(array_intersect($pageSlugs, self::FOOTER_PAGE_SLUGS)),
                'globalAboutPageExists' => \in_array(self::ABOUT_PAGE_SLUG, $pageSlugs, true),
            ];
        });
    }

    private function defaultSetting(): array
    {
        return [
            'id'                  => null,
            'website_name'        => 'Mon site',
            'description'         => '',
            'currency'            => 'EUR',
            'taxe_rate'           => 0,
            'street'              => '',
            'city'                => '',
            'code_postal'         => '',
            'state'               => '',
            'phone'               => '',
            'email'               => null,
            'facebookLink'        => null,
            'instaLink'           => null,
            'youtubeLink'         => null,
            'copyright'           => null,
            'copyrightUrl'        => null,
            'logo_filename'       => null,
            'logo_alt'            => null,
            'favicon_filename'    => null,
            'hero_video_filename' => null,
            'hero_poster_filename'=> null,
            'heroTitle'           => null,
            'heroButtonText'      => null,
            'heroButtonUrl'       => null,
            'home_hero_image_key'    => null,
            'home_hero_image_width'  => null,
            'home_hero_image_height' => null,
            'home_hero_portrait_key' => null,
        ];
    }

    public function invalidateSetting(): void
    {
        $this->cacheStorefront->invalidateTags([self::TAG_SETTING]);
    }

    public function invalidatePages(): void
    {
        $this->cacheStorefront->invalidateTags([self::TAG_PAGES]);
    }

    public function invalidateCategories(): void
    {
        $this->cacheStorefront->invalidateTags([self::TAG_CATEGORIES]);
    }

    public function invalidateAll(): void
    {
        $this->cacheStorefront->invalidateTags([self::TAG_GLOBALS]);
    }
}
