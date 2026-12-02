<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use Symfony\Contracts\Cache\CacheInterface;

/**
 * Les métriques du tableau de bord passent par du SQL propre à PostgreSQL (séries par jour) : en
 * SQLite, elles sont mises en cache d'avance, sous la clé de DashboardMetricsProvider. Les URL des
 * lignes restent calculées par DashboardController.
 *
 * La classe qui utilise ce trait appelle clearDashboardMetrics() dans son tearDown().
 */
trait DashboardMetricsCacheTrait
{
    private const DASHBOARD_METRICS_CACHE_KEY = 'admin.dashboard.metrics';

    /**
     * @param list<array<string, mixed>> $recentOrders            lignes des « dernières commandes »
     * @param list<array<string, mixed>> $recentImportantContacts lignes des « messages importants »
     */
    private function cacheDashboardMetrics(array $recentOrders = [], array $recentImportantContacts = []): void
    {
        $this->clearDashboardMetrics();
        $this->dashboardMetricsCache()->get(self::DASHBOARD_METRICS_CACHE_KEY, static fn (): array => [
            'kpis' => [
                'paid30' => 0, 'paid30Trend' => null, 'revenue30Cents' => 0, 'revenue30Trend' => null,
                'pendingPayments' => \count($recentOrders), 'failedPayments' => 0, 'refundedPayments' => 0,
                'toShip' => 0, 'fulfillment' => [], 'usersThisMonth' => 0,
            ],
            'recentOrders' => $recentOrders,
            'lowStock' => [],
            'lowStockCount' => 0,
            'recentImportantContacts' => $recentImportantContacts,
            'charts' => ['labels' => [], 'paidCount' => [], 'paidRevenueCents' => []],
        ]);
    }

    private function clearDashboardMetrics(): void
    {
        $this->dashboardMetricsCache()->delete(self::DASHBOARD_METRICS_CACHE_KEY);
    }

    private function dashboardMetricsCache(): CacheInterface
    {
        /** @var CacheInterface $cache */
        $cache = self::getContainer()->get('cache.app');

        return $cache;
    }
}
