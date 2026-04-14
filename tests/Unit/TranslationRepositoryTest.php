<?php

namespace Tests\Unit;

use App\Models\Tag;
use App\Models\Translation;
use App\Models\TranslationValue;
use App\Repositories\TranslationRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TranslationRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private TranslationRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = new TranslationRepository();
    }

    public function test_create_translation_persists_key_values_and_tags(): void
    {
        $data = [
            'key'    => 'welcome.title',
            'tags'   => ['mobile', 'web'],
            'values' => [
                ['locale' => 'en', 'value' => 'Welcome'],
                ['locale' => 'fr', 'value' => 'Bienvenue'],
            ],
        ];

        $translation = $this->repository->createTranslation($data);

        $this->assertDatabaseHas('translations', ['key' => 'welcome.title']);
        $this->assertDatabaseHas('translation_values', ['locale' => 'en', 'value' => 'Welcome']);
        $this->assertDatabaseHas('translation_values', ['locale' => 'fr', 'value' => 'Bienvenue']);
        $this->assertDatabaseHas('tags', ['name' => 'mobile']);
        $this->assertDatabaseHas('tags', ['name' => 'web']);
        $this->assertCount(2, $translation->tags);
        $this->assertCount(2, $translation->values);
    }

    public function test_update_translation_changes_key_and_upserts_values(): void
    {
        $translation = Translation::factory()->create(['key' => 'old.key']);
        $translation->values()->create(['locale' => 'en', 'value' => 'Old value']);

        $data = [
            'key'    => 'new.key',
            'tags'   => [],
            'values' => [['locale' => 'en', 'value' => 'New value']],
        ];

        $updated = $this->repository->updateTranslation($translation->id, $data);

        $this->assertSame('new.key', $updated->key);
        $this->assertDatabaseHas('translation_values', ['locale' => 'en', 'value' => 'New value']);
        $this->assertDatabaseMissing('translation_values', ['value' => 'Old value']);
    }

    public function test_get_all_translations_returns_paginator(): void
    {
        Translation::factory()->count(5)->create();

        $result = $this->repository->getAllTranslations(3);

        $this->assertSame(3, $result->perPage());
        $this->assertSame(5, $result->total());
    }

    public function test_search_by_key_filters_correctly(): void
    {
        Translation::factory()->create(['key' => 'nav.home']);
        Translation::factory()->create(['key' => 'nav.about']);
        Translation::factory()->create(['key' => 'user.profile']);

        $results = $this->repository->searchTranslations(key: 'nav');

        $this->assertCount(2, $results);
    }

    public function test_search_by_tag_filters_correctly(): void
    {
        $t1 = Translation::factory()->create(['key' => 'mobile.key']);
        $t2 = Translation::factory()->create(['key' => 'web.key']);

        $mobileTag = Tag::factory()->create(['name' => 'mobile']);
        $webTag    = Tag::factory()->create(['name' => 'web']);

        $t1->tags()->attach($mobileTag);
        $t2->tags()->attach($webTag);

        $results = $this->repository->searchTranslations(tag: 'mobile');

        $this->assertCount(1, $results);
        $this->assertSame('mobile.key', $results->first()->key);
    }

    public function test_search_by_content_filters_correctly(): void
    {
        $t1 = Translation::factory()->create(['key' => 'key.one']);
        $t2 = Translation::factory()->create(['key' => 'key.two']);

        $t1->values()->create(['locale' => 'en', 'value' => 'Hello world']);
        $t2->values()->create(['locale' => 'en', 'value' => 'Goodbye world']);

        $results = $this->repository->searchTranslations(content: 'Hello');

        $this->assertCount(1, $results);
        $this->assertSame('key.one', $results->first()->key);
    }

    public function test_build_export_map_returns_locale_keyed_structure(): void
    {
        $t = Translation::factory()->create(['key' => 'greeting']);
        $t->values()->createMany([
            ['locale' => 'en', 'value' => 'Hello'],
            ['locale' => 'fr', 'value' => 'Bonjour'],
        ]);

        $map = $this->repository->buildExportMap();

        $this->assertSame('Hello', $map['en']['greeting']);
        $this->assertSame('Bonjour', $map['fr']['greeting']);
    }
}
