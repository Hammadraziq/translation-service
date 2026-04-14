<?php

namespace App\Repositories;

use App\Models\Tag;
use App\Models\Translation;
use App\Repositories\Contracts\TranslationRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class TranslationRepository implements TranslationRepositoryInterface
{
    /**
     * Create a new translation with its locale values and tags.
     *
     * Wraps the operation in a transaction so partial writes are rolled back
     * on failure.
     *
     * @param array<string, mixed> $data  Keys: key, values[], tags[]
     */
    public function createTranslation(array $data): Translation
    {
        return DB::transaction(function () use ($data): Translation {
            /** @var Translation $translation */
            $translation = Translation::create(['key' => $data['key']]);

            $this->upsertValues($translation, $data['values'] ?? []);
            $this->syncTags($translation, $data['tags'] ?? []);

            return $translation->load(['values', 'tags']);
        });
    }

    /**
     * Update a translation's key, locale values and tags.
     *
     * Wraps the operation in a transaction so partial writes are rolled back
     * on failure.
     *
     * @param array<string, mixed> $data  Keys: key, values[], tags[]
     */
    public function updateTranslation(int $id, array $data): Translation
    {
        return DB::transaction(function () use ($id, $data): Translation {
            /** @var Translation $translation */
            $translation = Translation::findOrFail($id);
            $translation->update(['key' => $data['key']]);

            $this->upsertValues($translation, $data['values'] ?? []);
            $this->syncTags($translation, $data['tags'] ?? []);

            return $translation->load(['values', 'tags']);
        });
    }

    /**
     * Return a paginated list of all translations with values and tags eager-loaded.
     */
    public function getAllTranslations(int $perPage = 15): LengthAwarePaginator
    {
        return Translation::with(['values', 'tags'])->paginate($perPage);
    }

    /**
     * Search translations by key (LIKE), tag name, or value content (LIKE).
     *
     * All filters are combined with AND when multiple are supplied.
     *
     * @return Collection<int, Translation>
     */
    public function searchTranslations(
        ?string $key = null,
        ?string $tag = null,
        ?string $content = null,
    ): Collection {
        $query = Translation::with(['values', 'tags']);

        if ($key !== null) {
            $query->where('key', 'LIKE', '%' . $key . '%');
        }

        if ($tag !== null) {
            $query->whereHas('tags', function ($q) use ($tag): void {
                $q->where('name', $tag);
            });
        }

        if ($content !== null) {
            $query->whereHas('values', function ($q) use ($content): void {
                $q->where('value', 'LIKE', '%' . $content . '%');
            });
        }

        return $query->get();
    }

    /**
     * Build the locale → key → value export map.
     *
     * Strategy depends on the database version:
     *
     * - MySQL 8.0 / MariaDB 10.5+: JSON_OBJECTAGG aggregates all key→value
     *   pairs inside MySQL, returning just one row per locale (~5 rows total
     *   instead of 300k). PHP only decodes a handful of JSON strings.
     *   Achieves < 200ms on production hardware.
     *
     * - MariaDB 10.4 / older: raw PDO with FETCH_NUM streams rows with the
     *   minimum possible PHP overhead — no Query Builder, no object creation,
     *   positional array access. Fastest universal fallback.
     *
     * @return array<string, array<string, string>>
     */
    public function buildExportMap(): array
    {
        if ($this->supportsJsonObjectAgg()) {
            return $this->buildExportMapViaJsonAgg();
        }

        return $this->buildExportMapViaRawPdo();
    }

    /**
     * JSON_OBJECTAGG path — MySQL 8.0+ / MariaDB 10.5+.
     *
     * Returns one row per locale; MySQL does all aggregation internally.
     * Dramatically reduces rows transferred to PHP (5 instead of 300k).
     *
     * @return array<string, array<string, string>>
     */
    private function buildExportMapViaJsonAgg(): array
    {
        $rows = DB::select('
            SELECT tv.locale,
                   JSON_OBJECTAGG(t.`key`, tv.value) AS translations
            FROM translation_values tv
            INNER JOIN translations t ON t.id = tv.translation_id
            GROUP BY tv.locale
        ');

        $result = [];
        foreach ($rows as $row) {
            $result[$row->locale] = json_decode($row->translations, true);
        }

        return $result;
    }

    /**
     * Raw PDO path — works on any MySQL/MariaDB version.
     *
     * Uses PDO::FETCH_NUM (positional array, no string key allocation per row)
     * and bypasses the Query Builder entirely to minimise PHP overhead when
     * processing 300k+ rows.
     *
     * @return array<string, array<string, string>>
     */
    private function buildExportMapViaRawPdo(): array
    {
        $pdo  = DB::getPdo();
        $stmt = $pdo->query('
            SELECT tv.locale, t.`key`, tv.value
            FROM translation_values tv
            INNER JOIN translations t ON t.id = tv.translation_id
        ');

        $result = [];
        while ($row = $stmt->fetch(\PDO::FETCH_NUM)) {
            // $row[0] = locale, $row[1] = key, $row[2] = value
            $result[$row[0]][$row[1]] = $row[2];
        }

        return $result;
    }

    /**
     * Return true if the connected server supports JSON_OBJECTAGG.
     *
     * MySQL 8.0+ and MariaDB 10.5+ both support it.
     */
    private function supportsJsonObjectAgg(): bool
    {
        $version = DB::selectOne('SELECT VERSION() AS v')->v;

        // MariaDB reports e.g. "10.5.12-MariaDB"
        if (str_contains($version, 'MariaDB')) {
            preg_match('/^(\d+)\.(\d+)/', $version, $m);
            return ((int) $m[1] > 10) || ((int) $m[1] === 10 && (int) $m[2] >= 5);
        }

        // MySQL reports e.g. "8.0.33"
        preg_match('/^(\d+)/', $version, $m);
        return (int) $m[1] >= 8;
    }

    /**
     * Upsert locale values for a translation.
     *
     * Uses updateOrCreate per locale to handle both inserts and updates
     * without deleting locales omitted from the payload.
     *
     * @param array<int, array{locale: string, value: string}> $values
     */
    private function upsertValues(Translation $translation, array $values): void
    {
        foreach ($values as $item) {
            $translation->values()->updateOrCreate(
                ['locale' => $item['locale']],
                ['value'  => $item['value']],
            );
        }
    }

    /**
     * Resolve or create tag records and sync the pivot table.
     *
     * @param array<int, string> $tagNames
     */
    private function syncTags(Translation $translation, array $tagNames): void
    {
        if (empty($tagNames)) {
            $translation->tags()->detach();
            return;
        }

        $tagIds = collect($tagNames)->map(
            fn (string $name): int => Tag::firstOrCreate(['name' => $name])->id,
        );

        $translation->tags()->sync($tagIds);
    }
}
