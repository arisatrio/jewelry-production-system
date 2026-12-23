export type DashboardStatusKey =
    | 'draft'
    | 'confirmed'
    | 'inProgress'
    | 'overdue'
    | 'doneRangka'
    | 'doneBarangJadi';

export type DashboardTodayKey =
    | 'todayCreated'
    | 'todayInProcess'
    | 'todayTarget'
    | 'weekTarget'
    | 'needsAttention'
    | 'monthTarget'
    | 'todayCompleted';

export type DashboardChartKey =
    | 'productionTypes'
    | 'itemDistribution'
    | 'bottleneck'
    | 'forecast';

export type DashboardListKey =
    | DashboardStatusKey
    | DashboardTodayKey
    | DashboardChartKey;