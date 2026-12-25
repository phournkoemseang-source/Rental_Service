<?php

namespace App\Models\Concerns;

use App\Models\StoredFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Copies the photos a model points to into the database when it is saved, and
 * removes the copies it no longer uses. Models list their columns in photoColumns().
 */
trait KeepsPhotos
{
    // TiDB refuses rows over 6 MB.
    private static int $maxStoredBytes = 5767168;

    protected static function bootKeepsPhotos(): void
    {
        static::saved(function ($model) {
            if (!$model->wasRecentlyCreated && !$model->wasChanged($model->photoColumns())) {
                return;
            }
            $now = self::photoPathsIn($model->getAttributes(), $model->photoColumns());
            $before = self::photoPathsIn($model->getRawOriginal(), $model->photoColumns());
            try {
                foreach ($now as $path) {
                    self::keepPhoto($path);
                }
                StoredFile::whereIn('path', array_diff($before, $now))->delete();
            } catch (\Throwable $e) {
                Log::error('Could not keep a photo in the database: ' . $e->getMessage());
            }
        });

        static::deleted(function ($model) {
            StoredFile::whereIn('path', self::photoPathsIn($model->getAttributes(), $model->photoColumns()))->delete();
        });
    }

    private static function photoPathsIn(array $attributes, array $columns): array
    {
        $paths = [];
        foreach ($columns as $column) {
            $value = $attributes[$column] ?? null;
            $list = is_string($value) ? (json_decode($value, true) ?? $value) : $value;
            foreach ((array) $list as $path) {
                if (is_string($path) && $path !== '' && !preg_match('#^(https?:|data:)#i', $path)) {
                    $paths[] = preg_replace('#^/*(storage/)?#', '', $path);
                }
            }
        }

        return array_values(array_unique($paths));
    }

    private static function keepPhoto(string $path): void
    {
        $disk = Storage::disk('public');
        if (!$disk->exists($path) || StoredFile::where('path', $path)->exists()) {
            return;
        }
        if ($disk->size($path) > self::$maxStoredBytes) {
            Log::warning("Photo {$path} is too large to keep in the database.");
            return;
        }
        // Photo bytes are not text, so send them separately from the query.
        $pdo = StoredFile::query()->getConnection()->getPdo();
        $isMySql = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql';
        $isMySql && $pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, false);
        try {
            StoredFile::create([
                'path' => $path,
                'mime' => $disk->mimeType($path) ?: 'application/octet-stream',
                'data' => $disk->get($path),
            ]);
        } finally {
            $isMySql && $pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, true);
        }
    }
}
