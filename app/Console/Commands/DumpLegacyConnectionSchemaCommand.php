<?php

namespace App\Console\Commands;

use App\Support\LegacyConnectionSchemaManifest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DumpLegacyConnectionSchemaCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'legacy:schema-dump
                            {--connection=* : Connections to dump (second, third). Default: both}';

    /**
     * @var string
     */
    protected $description = 'Dump second/third database table columns into PHP manifests (no runtime schema queries)';

    public function handle(): int
    {
        /** @var list<string> $requested */
        $requested = $this->option('connection');

        if ($requested === []) {
            $requested = ['second', 'third'];
        }

        /** @var mixed $manifestPaths */
        $manifestPaths = config('database.legacy_schema_manifests', []);

        if (! is_array($manifestPaths)) {
            $this->error('config/database.php legacy_schema_manifests is missing or invalid.');

            return self::FAILURE;
        }

        foreach ($requested as $connection) {
            if (! is_string($connection) || $connection === '') {
                continue;
            }

            $path = $manifestPaths[$connection] ?? null;

            if (! is_string($path) || $path === '') {
                $this->error("No manifest path configured for connection [{$connection}].");

                return self::FAILURE;
            }

            try {
                DB::connection($connection)->getPdo();
            } catch (\Throwable $exception) {
                $this->error("Cannot connect to [{$connection}]: {$exception->getMessage()}");

                return self::FAILURE;
            }

            $payload = LegacyConnectionSchemaManifest::introspectConnection($connection);
            LegacyConnectionSchemaManifest::writeManifestFile($path, $payload);

            $tableCount = count($payload['columns']);
            $this->info("Wrote {$tableCount} tables from [{$payload['database']}] to {$path}");
        }

        return self::SUCCESS;
    }
}
