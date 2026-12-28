<?php

namespace App\Repositories\Dashboard;

use App\Repositories\ThirdConnectionSchema;
use App\Services\Dashboard\SpkDashboardFormatting;
use App\Services\Dashboard\SpkDashboardScope;
use Illuminate\Support\Facades\DB;

final class SpkDashboardMaterialRepository
{
    public function __construct(
        private ThirdConnectionSchema $schema,
        private SpkDashboardScope $scope,
    ) {}

    /**
     * @return array{issued: string, returned: string, used: string, difference: string}
     */
    public function gold(): array
    {
        $empty = [
            'issued' => '0.000',
            'returned' => '0.000',
            'used' => '0.000',
            'difference' => '0.000',
        ];

        if (! $this->schema->hasTable('trmaterialgold')) {
            return $empty;
        }

        $query = DB::connection('third')
            ->table('trmaterialgold')
            ->whereIn('transtype_id', [5, 6])
            ->whereNotNull('spk_id')
            ->where('spk_id', '>', 0);

        $this->scope->constrainToMonthScopedSpkIds($query);

        if ($this->schema->hasColumn('trmaterialgold', 'is_deleted')) {
            $query->where('is_deleted', 0);
        }

        $weights = (clone $query)->selectRaw('
            COALESCE(SUM(CASE WHEN transtype_id = 5 THEN weight ELSE 0 END), 0) as issued_sum,
            COALESCE(SUM(CASE WHEN transtype_id = 6 THEN weight ELSE 0 END), 0) as returned_sum
        ')->first();

        $issued = round((float) ($weights->issued_sum ?? 0), 3);
        $returned = round((float) ($weights->returned_sum ?? 0), 3);
        $used = round($issued - $returned, 2);
        $difference = round($issued - $used - $returned, 2);

        return [
            'issued' => SpkDashboardFormatting::weight($issued),
            'returned' => SpkDashboardFormatting::weight($returned),
            'used' => SpkDashboardFormatting::weight($used),
            'difference' => SpkDashboardFormatting::weight($difference),
        ];
    }

    /**
     * @return array{startCrt: string, endCrt: string, difference: string}
     */
    public function stone(): array
    {
        $empty = [
            'startCrt' => '0.0000',
            'endCrt' => '0.0000',
            'difference' => '0.0000',
        ];

        if (! $this->schema->hasTable('trstone')) {
            return $empty;
        }

        $query = DB::connection('third')
            ->table('trstone')
            ->whereIn('transtype_id', [7, 8])
            ->whereNotNull('spk_id')
            ->where('spk_id', '>', 0);

        $this->scope->constrainToMonthScopedSpkIds($query);

        if ($this->schema->hasColumn('trstone', 'is_deleted')) {
            $query->where('is_deleted', 0);
        }

        $crtTotals = (clone $query)->selectRaw('
            COALESCE(SUM(CASE WHEN transtype_id = 7 THEN crt ELSE 0 END), 0) as start_sum,
            COALESCE(SUM(CASE WHEN transtype_id = 8 THEN crt ELSE 0 END), 0) as end_sum
        ')->first();

        $startCrt = round((float) ($crtTotals->start_sum ?? 0), 4);
        $endCrt = round((float) ($crtTotals->end_sum ?? 0), 4);
        $difference = round($startCrt - $endCrt, 4);

        return [
            'startCrt' => number_format($startCrt, 4, '.', ''),
            'endCrt' => number_format($endCrt, 4, '.', ''),
            'difference' => number_format($difference, 4, '.', ''),
        ];
    }
}
