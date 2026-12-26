<?php

declare(strict_types=1);

namespace App\Twig;

use App\Asset\JsImportMap;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `{{ js_importmap() }}` : écrit l'import map des modules JS (JsImportMap). À placer dans le
 * <head>, avant tout <script type="module"> ; une seule par page.
 */
final class JsImportMapExtension extends AbstractExtension
{
    public function __construct(private readonly JsImportMap $importMap) {}

    /**
     * @return array<int, TwigFunction>
     */
    public function getFunctions(): array
    {
        return [
            new TwigFunction('js_importmap', $this->renderImportMap(...), ['is_safe' => ['html']]),
        ];
    }

    public function renderImportMap(): string
    {
        return '<script type="importmap">'.$this->importMap->toJson().'</script>';
    }
}
