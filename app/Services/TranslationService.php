<?php

namespace App\Services;

use App\Models\Translation;
use App\Repositories\Contracts\TranslationRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

class TranslationService
{
    private const EXPORT_CACHE_KEY = 'translation_export';

    public function __construct(
        private readonly TranslationRepositoryInterface $repository,
    ) {}

    /**
     * Create a new translation and invalidate the export cache.
     *
     * @param array<string, mixed> $data
     */
    public function create(array $data): Translation
    {
        $translation = $this->repository->createTranslation($data);
        Cache::forget(self::EXPORT_CACHE_KEY);

        return $translation;
    }

    /**
     * Update an existing translation and invalidate the export cache.
     *
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): Translation
    {
        $translation = $this->repository->updateTranslation($id, $data);
        Cache::forget(self::EXPORT_CACHE_KEY);

        return $translation;
    }

    /**
     * Return a paginated list of all translations.
     */
    public function list(int $perPage = 15): LengthAwarePaginator
    {
        return $this->repository->getAllTranslations($perPage);
    }

    /**
     * Search translations by optional key, tag name, or content filters.
     *
     * @return Collection<int, Translation>
     */
    public function search(
        ?string $key = null,
        ?string $tag = null,
        ?string $content = null,
    ): Collection {
        return $this->repository->searchTranslations($key, $tag, $content);
    }

    /**
     * Return all translations as a locale → key → value map, cached indefinitely.
     *
     * The cache is busted on every create() and update() call so consumers
     * always receive fresh data after a write.
     *
     * @return array<string, array<string, string>>
     */
    public function export(): array
    {
        return Cache::rememberForever(
            self::EXPORT_CACHE_KEY,
            fn (): array => $this->repository->buildExportMap(),
        );
    }
}
