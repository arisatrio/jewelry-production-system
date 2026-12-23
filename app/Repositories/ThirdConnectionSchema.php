<?php

namespace App\Repositories;

use App\Repositories\Concerns\ReadsLegacySchemaManifest;

/**
 * Schema metadata for the legacy {@code third} database connection.
 *
 * When {@see database/schema/third.manifest.php} exists, no information_schema queries run.
 */
final class ThirdConnectionSchema
{
    use ReadsLegacySchemaManifest;

    protected function legacySchemaConnection(): string
    {
        return 'third';
    }
}
