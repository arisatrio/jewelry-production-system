<?php

namespace App\Services\Dashboard;

/**
 * Valid keys for {@see SpkDashboardReport::resolveDashboardList()} / dashboard/spk-list.
 */
final class DashboardListKey
{
    /**
     * @var list<string>
     */
    public const KEYS = [
        'draft',
        'confirmed',
        'inProgress',
        'overdue',
        'doneRangka',
        'doneBarangJadi',
        'todayCreated',
        'todayInProcess',
        'todayTarget',
        'weekTarget',
        'needsAttention',
        'monthTarget',
        'todayCompleted',
        'productionTypes',
        'itemDistribution',
        'bottleneck',
        'forecast',
    ];
}
