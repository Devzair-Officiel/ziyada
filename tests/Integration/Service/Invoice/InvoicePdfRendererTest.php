<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Invoice;

use App\Entity\Invoice;
use App\Entity\Order;
use App\Entity\OrderDetails;
use App\Entity\User;
use App\Enum\FulfillmentStatus;
use App\Enum\PaymentStatus;
use App\Service\Invoice\InvoicePdfRenderer;
use App\Tests\SqliteTestDatabaseTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Filesystem\Filesystem;
use Twig\Environment;

/**
 * Facture PDF rendue par Dompdf : gabarit Twig réel, entités en mémoire.
 *
 * Le rendu Twig calcule les globales du storefront (StorefrontGlobalsExtension), qui interrogent
 * la base quand leur cache est vide : base SQLite vide, pour que le test ne dépende pas d'un cache
 * rempli par un test précédent.
 *
 * Le logo du vendeur est lu dans un dossier public temporaire (public/assets/images/setting/),
 * comme celui que remplit l'admin des réglages.
 */
final class InvoicePdfRendererTest extends KernelTestCase
{
    use SqliteTestDatabaseTrait;

    private const LOGO_FILENAME = 'logo-test.png';
    private const LOGO_WIDTH = 24;
    private const LOGO_HEIGHT = 8;

    private string $projectDir;
    private InvoicePdfRenderer $renderer;

    protected function setUp(): void
    {
        $this->useSqliteTestDatabase();
        self::bootKernel();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        $this->createSqliteTestSchema($em);

        $this->projectDir = sys_get_temp_dir().'/ziyada-invoice-pdf-'.bin2hex(random_bytes(6));
        $logoDir = $this->projectDir.'/public/assets/images/setting';
        (new Filesystem())->mkdir($logoDir);
        $image = imagecreatetruecolor(self::LOGO_WIDTH, self::LOGO_HEIGHT);
        self::assertNotFalse($image);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 46, 110, 70));
        imagepng($image, $logoDir.'/'.self::LOGO_FILENAME);

        /** @var Environment $twig */
        $twig = self::getContainer()->get('twig');
        $this->renderer = new InvoicePdfRenderer($twig, new ParameterBag(['kernel.project_dir' => $this->projectDir]));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);

        parent::tearDown();

        $this->dropSqliteTestDatabase();
    }

    public function testRendersAOnePagePdfWithEmbeddedFont(): void
    {
        $pdf = $this->renderer->render($this->createInvoice(self::LOGO_FILENAME));

        self::assertSame('%PDF-', substr($pdf, 0, 5), 'En-tête PDF.');
        self::assertGreaterThanOrEqual(1, self::occurrences('#/Type\s*/Page\b(?!s)#', $pdf), 'Au moins une page.');
        // Police DejaVu Sans intégrée (sous-ensemble) : les accents ne dépendent pas des polices du lecteur
        self::assertGreaterThanOrEqual(1, self::occurrences('#/BaseFont\s*/[A-Z]{6}\+DejaVuSans\b#', $pdf), 'Police DejaVu Sans.');
        self::assertGreaterThanOrEqual(1, self::occurrences('#/FontFile2\b#', $pdf), 'Fichier de police intégré.');
    }

    public function testEmbedsSellerLogoFromPublicDirectory(): void
    {
        $pdf = $this->renderer->render($this->createInvoice(self::LOGO_FILENAME));

        self::assertGreaterThanOrEqual(1, self::occurrences('#/Subtype\s*/Image#', $pdf), 'Logo intégré comme image.');
        self::assertGreaterThanOrEqual(1, self::occurrences(sprintf('#/Width\s+%d\b#', self::LOGO_WIDTH), $pdf), 'Largeur du logo.');
        self::assertGreaterThanOrEqual(1, self::occurrences(sprintf('#/Height\s+%d\b#', self::LOGO_HEIGHT), $pdf), 'Hauteur du logo.');
    }

    public function testRendersWithoutImageWhenNoLogo(): void
    {
        $pdf = $this->renderer->render($this->createInvoice(''));

        self::assertSame('%PDF-', substr($pdf, 0, 5), 'En-tête PDF.');
        self::assertSame(0, self::occurrences('#/Subtype\s*/Image#', $pdf), 'Aucune image sans logo.');
    }

    public function testFilenameUsesInvoiceNumber(): void
    {
        self::assertSame('facture-FAC-2026-0001.pdf', $this->renderer->getFilename($this->createInvoice('')));
    }

    /**
     * Occurrences d'un motif dans le PDF : un échec affiche le compte, pas le binaire entier.
     */
    private static function occurrences(string $pattern, string $pdf): int
    {
        return (int) preg_match_all($pattern, $pdf);
    }

    /** Facture émise d'une commande payée à deux lignes accentuées. */
    private function createInvoice(string $logoFilename): Invoice
    {
        $customer = (new User())
            ->setEmail('client@example.test')
            ->setFirstname('Hélène')
            ->setLastname('Lefèvre-Çelik');
        $order = (new Order())
            ->setUser($customer)
            ->setOrderReference('ZY-TEST-0001')
            ->setPaymentStatus(PaymentStatus::Paye)
            ->setFulfillmentStatus(FulfillmentStatus::Preparation)
            ->setCarrierNameSnapshot('Colissimo Domicile')
            ->setCarrierPriceSnapshotCents(590)
            ->setItemsTotalHtCents(2808)
            ->setTaxAmountCents(562)
            ->setOrderTotalTtcCents(3960)
            ->setPaymentMethodNameSnapshot('Carte bancaire')
            ->setBillingAddress("Hélène Lefèvre-Çelik\n3 allée des Châtaigniers\n69003 Lyon")
            ->setPaidAt(new \DateTimeImmutable('2026-11-30 14:32:00'));
        foreach ([
            ['Huile de nigelle pressée à froid — 100 ml', 1290, 2, 430],
            ['Savon à l\'argile verte & beurre de karité', 790, 1, 132],
        ] as [$name, $unitPriceCents, $quantity, $taxAmountCents]) {
            $order->addOrderDetail((new OrderDetails())
                ->setProductName($name)
                ->setUnitPriceCents($unitPriceCents)
                ->setQuantity($quantity)
                ->setTaxAmountCents($taxAmountCents)
                ->setLineTotalCents($unitPriceCents * $quantity));
        }

        return (new Invoice())
            ->setInvoiceNumber('FAC-2026-0001')
            ->setCustomerOrder($order)
            ->setSellerSnapshot([
                'name' => 'Ziyada',
                'siret' => '12345678900012',
                'street' => '12 rue de l\'Épée-de-Bois',
                'city' => 'Paris',
                'code_postal' => '75005',
                'state' => 'Île-de-France',
                'phone' => '01 23 45 67 89',
                'email' => 'contact@example.test',
                'website_name' => 'Ziyada',
                'logo_filename' => $logoFilename,
                'legal_mentions' => 'Mentions de test (é, è, à, ç, œ, €).',
                'paid_at' => '30/11/2026',
                'payment_method_name' => 'Carte bancaire',
            ])
            ->issue();
    }
}
