<?php

namespace Tests\Feature;

use App\Models\Tag;
use App\Models\Translation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TranslationApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    // -------------------------------------------------------------------------
    // Store
    // -------------------------------------------------------------------------

    public function test_authenticated_user_can_create_translation(): void
    {
        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/translations', [
                'key'    => 'welcome.title',
                'tags'   => ['mobile'],
                'values' => [
                    ['locale' => 'en', 'value' => 'Welcome'],
                    ['locale' => 'fr', 'value' => 'Bienvenue'],
                ],
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('key', 'welcome.title');

        $this->assertDatabaseHas('translations', ['key' => 'welcome.title']);
        $this->assertDatabaseHas('translation_values', ['locale' => 'en', 'value' => 'Welcome']);
    }

    public function test_create_requires_authentication(): void
    {
        $this->postJson('/api/translations', ['key' => 'test'])
            ->assertStatus(401);
    }

    public function test_create_fails_with_duplicate_key(): void
    {
        Translation::factory()->create(['key' => 'duplicate.key']);

        $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/translations', [
                'key'    => 'duplicate.key',
                'values' => [['locale' => 'en', 'value' => 'Hello']],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['key']);
    }

    public function test_create_fails_without_values(): void
    {
        $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/translations', ['key' => 'some.key'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['values']);
    }

    // -------------------------------------------------------------------------
    // Update
    // -------------------------------------------------------------------------

    public function test_authenticated_user_can_update_translation(): void
    {
        $translation = Translation::factory()->create(['key' => 'old.key']);

        $response = $this->actingAs($this->user, 'sanctum')
            ->putJson("/api/translations/{$translation->id}", [
                'key'    => 'new.key',
                'tags'   => [],
                'values' => [['locale' => 'en', 'value' => 'Updated']],
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('key', 'new.key');

        $this->assertDatabaseHas('translations', ['key' => 'new.key']);
        $this->assertDatabaseMissing('translations', ['key' => 'old.key']);
    }

    public function test_update_returns_404_for_nonexistent_translation(): void
    {
        $this->actingAs($this->user, 'sanctum')
            ->putJson('/api/translations/99999', [
                'key'    => 'any.key',
                'values' => [['locale' => 'en', 'value' => 'val']],
            ])
            ->assertStatus(404);
    }

    // -------------------------------------------------------------------------
    // Index / List
    // -------------------------------------------------------------------------

    public function test_list_returns_paginated_translations(): void
    {
        Translation::factory()->count(20)->create();

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/translations');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data',
                'meta' => ['current_page', 'last_page', 'total'],
            ]);

        $this->assertSame(20, $response->json('meta.total'));
    }

    public function test_list_requires_authentication(): void
    {
        $this->getJson('/api/translations')->assertStatus(401);
    }

    // -------------------------------------------------------------------------
    // Search
    // -------------------------------------------------------------------------

    public function test_search_by_key(): void
    {
        Translation::factory()->create(['key' => 'nav.home']);
        Translation::factory()->create(['key' => 'nav.about']);
        Translation::factory()->create(['key' => 'user.profile']);

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/translations/search?key=nav');

        $response->assertStatus(200);
        $this->assertCount(2, $response->json('data'));
    }

    public function test_search_by_tag(): void
    {
        $t1 = Translation::factory()->create(['key' => 'mobile.key']);
        $t2 = Translation::factory()->create(['key' => 'web.key']);

        $mobileTag = Tag::factory()->create(['name' => 'mobile']);
        $webTag    = Tag::factory()->create(['name' => 'web']);

        $t1->tags()->attach($mobileTag);
        $t2->tags()->attach($webTag);

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/translations/search?tag=mobile');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
        $this->assertSame('mobile.key', $response->json('data.0.key'));
    }

    public function test_search_by_content(): void
    {
        $t1 = Translation::factory()->create(['key' => 'key.one']);
        $t2 = Translation::factory()->create(['key' => 'key.two']);

        $t1->values()->create(['locale' => 'en', 'value' => 'Hello world']);
        $t2->values()->create(['locale' => 'en', 'value' => 'Goodbye world']);

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/translations/search?content=Hello');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
    }

    public function test_search_returns_empty_when_no_match(): void
    {
        Translation::factory()->create(['key' => 'some.key']);

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/translations/search?key=nonexistent');

        $response->assertStatus(200);
        $this->assertCount(0, $response->json('data'));
    }
}
