<?php

namespace App\Repositories;

use App\Repositories\Concerns\ReadsLegacySchemaManifest;

/**
 * Schema metadata for the legacy {@code second} database connection.
 *
 * When {@see database/schema/second.manifest.php} exists, no information_schema queries run.
 */
final class SecondConnectionSchema
{
    use ReadsLegacySchemaManifest;

    protected function legacySchemaConnection(): string
    {
        return 'second';
    }
}
