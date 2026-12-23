<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;

final class LegacyConnectionSchemaManifest
{
    /**
     * @return array<string, list<string>>|null column names keyed by bare table name
     */
    public static function columnsForConnection(string $connection): ?array
    {
        /** @var mixed $paths */
        $paths = config('database.legacy_schema_manifests', []);

        if (! is_array($paths)) {
            return null;
        }

        $path = $paths[$connection] ?? null;

        if (! is_string($path) || ! is_readable($path)) {
            return null;
        }

        /** @var mixed $data */
        $data = require $path;

        if (! is_array($data)) {
            return null;
        }

        $configuredDatabase = self::configuredDatabaseName($connection);

        if ($configuredDatabase === null) {
            return null;
        }

        $manifestDatabase = $data['database'] ?? null;

        if (! is_string($manifestDatabase) || $manifestDatabase !== $configuredDatabase) {
            return null;
        }

        /** @var mixed $columns */
        $columns = $data['columns'] ?? null;

        if (! is_array($columns)) {
            return null;
        }

        /** @var array<string, list<string>> $normalized */
        $normalized = [];

        foreach ($columns as $table => $names) {
            if (! is_string($table) || ! is_array($names)) {
                continue;
            }

            $tableName = self::normalizeTableName($table, $manifestDatabase);

            if ($tableName === null) {
                continue;
            }

            $normalized[$tableName] = array_values(array_map(
                static fn (mixed $name): string => (string) $name,
                $names,
            ));
        }

        return $normalized;
    }

    /**
     * @return array{
     *     connection: string,
     *     database: string,
     *     generated_at: string,
     *     columns: array<string, list<string>>
     * }
     */
    public static function introspectConnection(string $connection): array
    {
        $database = self::configuredDatabaseName($connection);

        if ($database === null || $database === '') {
            throw new \InvalidArgumentException("Database name is not configured for connection [{$connection}].");
        }

        $builder = Schema::connection($connection);

        /** @var list<string> $tableNames */
        $tableNames = collect($builder->getTableListing())
            ->map(fn (string $table): ?string => self::normalizeTableName($table, $database))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        $columns = [];

        foreach ($tableNames as $table) {
            $columns[$table] = $builder->getColumnListing($table);
        }

        return [
            'connection' => $connection,
            'database' => $database,
            'generated_at' => now()->toIso8601String(),
            'columns' => $columns,
        ];
    }

    /**
     * @param  array{
     *     connection: string,
     *     database: string,
     *     generated_at: string,
     *     columns: array<string, list<string>>
     * }  $payload
     */
    public static function writeManifestFile(string $path, array $payload): void
    {
        $directory = dirname($path);

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $export = var_export($payload, true);
        $contents = <<<PHP
<?php

/**
 * Auto-generated legacy schema manifest. Regenerate with:
 * php artisan legacy:schema-dump
 */
return {$export};

PHP;

        file_put_contents($path, $contents);
    }

    private static function configuredDatabaseName(string $connection): ?string
    {
        $database = config("database.connections.{$connection}.database");

        return is_string($database) && $database !== '' ? $database : null;
    }

    private static function normalizeTableName(string $table, string $database): ?string
    {
        if (! str_contains($table, '.')) {
            return $table;
        }

        [$schema, $name] = explode('.', $table, 2);

        if ($schema !== $database || $name === '') {
            return null;
        }

        return $name;
    }
}
