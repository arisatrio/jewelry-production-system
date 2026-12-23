<?php

namespace App\Repositories\Concerns;

use App\Support\LegacyConnectionSchemaManifest;
use Illuminate\Support\Facades\Schema;

trait ReadsLegacySchemaManifest
{
    private bool $manifestResolved = false;

    /** @var array<string, list<string>>|null */
    private ?array $manifestColumns = null;

    /** @var array<string, bool> */
    private array $runtimeTables = [];

    /** @var array<string, list<string>> */
    private array $runtimeColumnNamesByTable = [];

    abstract protected function legacySchemaConnection(): string;

    /**
     * @return array<string, list<string>>|null
     */
    private function manifestColumns(): ?array
    {
        if (! $this->manifestResolved) {
            $this->manifestColumns = LegacyConnectionSchemaManifest::columnsForConnection(
                $this->legacySchemaConnection(),
            );
            $this->manifestResolved = true;
        }

        return $this->manifestColumns;
    }

    private function usesManifest(): bool
    {
        return $this->manifestColumns() !== null;
    }

    public function hasTable(string $table): bool
    {
        $manifest = $this->manifestColumns();

        if ($manifest !== null) {
            return array_key_exists($table, $manifest);
        }

        if (! array_key_exists($table, $this->runtimeTables)) {
            $this->runtimeTables[$table] = Schema::connection($this->legacySchemaConnection())->hasTable($table);
        }

        return $this->runtimeTables[$table];
    }

    public function hasColumn(string $table, string $column): bool
    {
        if (! $this->hasTable($table)) {
            return false;
        }

        $column = strtolower($column);

        foreach ($this->columnNamesForTable($table) as $name) {
            if (strtolower($name) === $column) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function columnNames(string $table): array
    {
        if (! $this->hasTable($table)) {
            return [];
        }

        return $this->columnNamesForTable($table);
    }

    /**
     * @return list<string>
     */
    private function columnNamesForTable(string $table): array
    {
        $manifest = $this->manifestColumns();

        if ($manifest !== null) {
            return $manifest[$table] ?? [];
        }

        if (! array_key_exists($table, $this->runtimeColumnNamesByTable)) {
            $this->runtimeColumnNamesByTable[$table] = Schema::connection($this->legacySchemaConnection())
                ->getColumnListing($table);
        }

        return $this->runtimeColumnNamesByTable[$table];
    }
}
