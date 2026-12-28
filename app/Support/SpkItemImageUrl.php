<?php

namespace App\Support;

use App\Models\Production;

class SpkItemImageUrl
{
    /**
     * Resolve SPK item image URL from file_name.
     *
     * Legacy rows store a bare filename on GCS (production_image_base_url).
     * New uploads are stored as a filename in bucket system-mahakarya/produksi.
     * Older local paths (spk/{id}/file.jpg) remain readable from /storage.
     */
    public static function fromFileName(?string $fileName): ?string
    {
        if (! filled($fileName)) {
            return null;
        }

        $path = trim(str_replace('\\', '/', (string) $fileName));

        if ($path === '' || $path === '-') {
            return null;
        }

        if (
            str_starts_with($path, 'http://')
            || str_starts_with($path, 'https://')
            || str_starts_with($path, '//')
        ) {
            return str_starts_with($path, '//')
                ? 'https:'.$path
                : $path;
        }

        if (str_starts_with($path, '/')) {
            $absolutePath = rtrim($path, '/');

            if ($absolutePath === '' || $absolutePath === '/storage') {
                return null;
            }

            return $path;
        }

        $path = preg_replace('#^/?storage/#', '', $path) ?? $path;
        $path = ltrim($path, '/');

        if ($path === '' || $path === '.' || $path === '-') {
            return null;
        }

        if (str_starts_with($path, 'spk/')) {
            return '/storage/'.$path;
        }

        $base = rtrim((string) config('spk.production_image_base_url'), '/').'/';

        return $base.$path;
    }

    public static function forProduction(Production $production): ?string
    {
        $production->loadMissing('sku');

        $skuUrl = $production->sku?->resolvedImageUrl();
        $fromFile = self::fromFileName($production->file_name);

        if ($skuUrl === null) {
            return $fromFile;
        }

        if ($fromFile === null) {
            return $skuUrl;
        }

        if ($fromFile === $skuUrl) {
            return $skuUrl;
        }

        $stored = trim(str_replace('\\', '/', (string) $production->file_name));

        if ($stored !== '' && self::looksLikeUploadedProductionImage($stored)) {
            return $fromFile;
        }

        return $skuUrl;
    }

    private static function looksLikeUploadedProductionImage(string $stored): bool
    {
        return preg_match('/^\d+\.[a-z0-9]{2,5}$/i', $stored) === 1;
    }

    /**
     * Resolve foto barang jadi dari nilai kolom spk.foto_brj.
     *
     * Unggahan baru disimpan di produksi/brj/ (nilai DB: brj/{nama}.jpg).
     */
    public static function fromFotoBrj(?string $fileName): ?string
    {
        if (! filled($fileName)) {
            return null;
        }

        $path = trim(str_replace('\\', '/', (string) $fileName));

        if ($path === '' || $path === '-') {
            return null;
        }

        if (
            str_starts_with($path, 'http://')
            || str_starts_with($path, 'https://')
        ) {
            return $path;
        }

        $path = ltrim($path, '/');

        if (str_starts_with($path, 'brj/')) {
            $base = rtrim((string) config('spk.production_image_base_url'), '/').'/';

            return $base.$path;
        }

        return self::fromFileName($fileName);
    }
}
