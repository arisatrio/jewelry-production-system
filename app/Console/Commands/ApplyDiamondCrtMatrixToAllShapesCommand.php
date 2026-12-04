<?php

namespace App\Console\Commands;

use App\Support\DiamondCrtMatrixSettings;
use Illuminate\Console\Command;

class ApplyDiamondCrtMatrixToAllShapesCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'diamond-crt-matrix:apply-all-shapes';

    /**
     * @var string
     */
    protected $description = 'Terapkan range CRT dossier kanonis ke semua shape aktif di database';

    public function handle(DiamondCrtMatrixSettings $settings): int
    {
        $rows = array_map(
            fn (array $row): array => [
                'crt_min' => $row['crtMin'],
                'crt_max' => $row['crtMax'],
            ],
            $settings->rows(),
        );

        if ($rows === []) {
            $this->error('Tidak ada range CRT referensi. Isi Matrix CRT Dossier terlebih dahulu.');

            return self::FAILURE;
        }

        $settings->sync($rows, 'system');

        $this->info('Matrix CRT dossier disalin ke semua shape aktif ('.count($rows).' range).');

        return self::SUCCESS;
    }
}
