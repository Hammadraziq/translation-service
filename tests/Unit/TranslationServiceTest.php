<?php

namespace Tests\Unit;

use App\Models\Translation;
use App\Repositories\Contracts\TranslationRepositoryInterface;
use App\Services\TranslationService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class TranslationServiceTest extends TestCase
{
    private TranslationRepositoryInterface&MockInterface $repository;
    private TranslationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->repository = Mockery::mock(TranslationRepositoryInterface::class);
        $this->service    = new TranslationService($this->repository);
    }

    public function test_create_delegates_to_repository_and_busts_cache(): void
    {
        $translation = new Translation(['key' => 'test.key']);
        $data        = ['key' => 'test.key', 'tags' => [], 'values' => []];

        $this->repository
            ->shouldReceive('createTranslation')
            ->once()
            ->with($data)
            ->andReturn($translation);

        Cache::put('translation_export', ['en' => ['old' => 'data']]);

        $result = $this->service->create($data);

        $this->assertSame($translation, $result);
        $this->assertFalse(Cache::has('translation_export'));
    }

    public function test_update_delegates_to_repository_and_busts_cache(): void
    {
        $translation = new Translation(['key' => 'updated.key']);
        $data        = ['key' => 'updated.key', 'tags' => [], 'values' => []];

        $this->repository
            ->shouldReceive('updateTranslation')
            ->once()
            ->with(1, $data)
            ->andReturn($translation);

        Cache::put('translation_export', ['en' => ['old' => 'data']]);

        $result = $this->service->update(1, $data);

        $this->assertSame($translation, $result);
        $this->assertFalse(Cache::has('translation_export'));
    }

    public function test_list_delegates_to_repository(): void
    {
        $paginator = new LengthAwarePaginator([], 0, 15);

        $this->repository
            ->shouldReceive('getAllTranslations')
            ->once()
            ->with(15)
            ->andReturn($paginator);

        $result = $this->service->list();

        $this->assertSame($paginator, $result);
    }

    public function test_search_delegates_to_repository(): void
    {
        $collection = new Collection([]);

        $this->repository
            ->shouldReceive('searchTranslations')
            ->once()
            ->with('nav', 'mobile', null)
            ->andReturn($collection);

        $result = $this->service->search(key: 'nav', tag: 'mobile', content: null);

        $this->assertSame($collection, $result);
    }

    public function test_export_returns_cached_result_on_second_call(): void
    {
        $map = ['en' => ['key' => 'value']];

        $this->repository
            ->shouldReceive('buildExportMap')
            ->once()
            ->andReturn($map);

        $first  = $this->service->export();
        $second = $this->service->export();

        $this->assertSame($map, $first);
        $this->assertSame($map, $second);
    }

    public function test_export_builds_fresh_map_after_create(): void
    {
        $translation = new Translation(['key' => 'new.key']);
        $data        = ['key' => 'new.key', 'tags' => [], 'values' => []];

        $this->repository->shouldReceive('createTranslation')->once()->andReturn($translation);
        $this->repository->shouldReceive('buildExportMap')->twice()->andReturn(['en' => []]);

        $this->service->export();
        $this->service->create($data);
        $this->service->export();
    }
}
