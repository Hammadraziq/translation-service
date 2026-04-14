<?php

namespace App\Repositories\Contracts;

use App\Models\Translation;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface TranslationRepositoryInterface
{
    /**
     * Create a new translation with values and tags.
     *
     * @param array<string, mixed> $data
     */
    public function createTranslation(array $data): Translation;

    /**
     * Update an existing translation's key, values and tags.
     *
     * @param array<string, mixed> $data
     */
    public function updateTranslation(int $id, array $data): Translation;

    /**
     * Return a paginated list of all translations with values and tags eager-loaded.
     */
    public function getAllTranslations(int $perPage = 15): LengthAwarePaginator;

    /**
     * Search translations by key (LIKE), tag name, or value content (LIKE).
     *
     * @return Collection<int, Translation>
     */
    public function searchTranslations(
        ?string $key = null,
        ?string $tag = null,
        ?string $content = null,
    ): Collection;

    /**
     * Build the locale → key → value export map for all translations.
     *
     * @return array<string, array<string, string>>
     */
    public function buildExportMap(): array;
}
