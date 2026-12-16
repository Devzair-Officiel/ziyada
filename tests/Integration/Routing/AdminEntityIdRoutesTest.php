<?php

declare(strict_types=1);

namespace App\Tests\Integration\Routing;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Garde-fou de l'avis EasyAdmin GHSA-2jh6-r7qp-8fg4 (corrigé en 5.11.2) : quand une route d'action
 * déclare {entityId} et {id}, EasyAdmin < 5.11.2 vérifie la permission sur l'entité de {id} mais
 * l'action reçoit celle de {entityId}.
 *
 * Ce test prouve notre exposition, pas la vulnérabilité : il échoue si une route de l'admin déclare
 * {id} en plus de {entityId}, quelle que soit la version d'EasyAdmin.
 */
final class AdminEntityIdRoutesTest extends KernelTestCase
{
    /** Routes des actions personnalisées (#[AdminRoute]) : elles doivent faire partie des routes contrôlées. */
    private const CUSTOM_ACTION_ROUTES = [
        'admin_invoice_download_pdf',
        'admin_order_process_refund',
        'admin_order_send_refund_email',
        'admin_order_ship_order',
        'admin_review_approve_review',
        'admin_review_reject_review',
        'admin_shipment_create_label',
        'admin_shipment_download_label',
        'admin_shipment_sync_tracking',
    ];

    public function testNoAdminRouteDeclaresIdBesideEntityId(): void
    {
        self::bootKernel();

        /** @var RouterInterface $router */
        $router = self::getContainer()->get('router');

        $checked = [];
        $offending = [];
        foreach ($router->getRouteCollection()->all() as $name => $route) {
            if (!str_starts_with($route->getPath(), '/admin/')) {
                continue;
            }

            $variables = $route->compile()->getVariables();
            if (!\in_array('entityId', $variables, true)) {
                continue;
            }

            $checked[] = $name;
            if (\in_array('id', $variables, true)) {
                $offending[] = $name.' ('.$route->getPath().')';
            }
        }

        foreach (self::CUSTOM_ACTION_ROUTES as $name) {
            self::assertContains($name, $checked, \sprintf('La route %s n\'a pas de placeholder {entityId} ou n\'existe plus.', $name));
        }
        self::assertSame([], $offending, 'Routes de l\'admin avec {id} en plus de {entityId} : renommer {id} (avis GHSA-2jh6-r7qp-8fg4).');
    }
}
