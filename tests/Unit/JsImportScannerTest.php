<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Tests\JsImportScanner;
use PHPUnit\Framework\TestCase;

/**
 * Le relevé d'imports qui sert à JsModuleVersioningTest : toutes les formes d'import, les deux
 * types de guillemets, rien dans les commentaires.
 */
final class JsImportScannerTest extends TestCase
{
    public function testFindsEveryImportForm(): void
    {
        $source = <<<'JS'
            import { a } from "./a.js";
            import b from './b.js'
            import {
                c1,
                c2 as c3,
            } from "../c.js";
            import * as ns from './d.js';
            import def, { e } from "./e.js";
            export { f } from "./f.js";
            export * from './g.js';
            export * as h from "./h.js";
            import "./i.js";
            import './j.js'
            const k = await import("./k.js");
            const l = import( './l.js' );
            import m from "/assets/js/m.js";
            export const notAnImport = "./x.js";
            export function n() { return obj.import("./not-a-module.js"); }
            const url = "https://example.test/path"; // import z from "./commented.js"
            /* import y from "./block.js"; */
            /**
             * import w from './doc.js'
             */
            JS;

        self::assertSame(
            ['./a.js', './b.js', '../c.js', './d.js', './e.js', './f.js', './g.js', './h.js', './i.js', './j.js', './k.js', './l.js', '/assets/js/m.js'],
            JsImportScanner::specifiers($source),
        );
    }

    public function testResolvesRelativeToTheImporter(): void
    {
        self::assertSame('assets/js/modules/cart.js', JsImportScanner::resolve('assets/js/main.js', './modules/cart.js'));
        self::assertSame('assets/js/utils/fetch.js', JsImportScanner::resolve('assets/js/modules/cart.js', '../utils/fetch.js'));
        self::assertSame('assets/js/utils/fetch.js', JsImportScanner::resolve('assets/js/pages/checkout/stripe.js', '../../utils/fetch.js'));
        self::assertSame('assets/js/pages/checkout/pickup-point-map.js', JsImportScanner::resolve('assets/js/pages/checkout/pickup-point.js', './pickup-point-map.js'));
        self::assertSame('assets/js/m.js', JsImportScanner::resolve('assets/js/main.js', '/assets/js/m.js'));
        self::assertNull(JsImportScanner::resolve('assets/js/main.js', 'lodash'));
    }
}
