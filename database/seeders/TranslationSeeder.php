<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TranslationSeeder extends Seeder
{
    private const TOTAL_TRANSLATIONS = 100_000;
    private const CHUNK_SIZE         = 1_000;
    private const LOCALES            = ['en', 'fr', 'es', 'de', 'ar'];
    private const TAG_NAMES          = ['mobile', 'desktop', 'web', 'api', 'admin'];

    /**
     * Seed 100k translations, 3 locale values each, and 2–3 tags per translation.
     *
     * Uses raw DB::table()->insert() in chunks of 1000 rows for maximum
     * throughput. Eloquent model overhead would make this 10–20× slower.
     */
    public function run(): void
    {
        $this->command->info('Seeding translations...');

        DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        DB::table('translation_tag')->truncate();
        DB::table('translation_values')->truncate();
        DB::table('translations')->truncate();
        DB::table('tags')->truncate();
        DB::statement('SET FOREIGN_KEY_CHECKS=1;');

        // Seed predefined tags and capture their IDs
        $tagIds = [];
        foreach (self::TAG_NAMES as $name) {
            $tagIds[] = DB::table('tags')->insertGetId([
                'name'       => $name,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $total       = self::TOTAL_TRANSLATIONS;
        $chunkSize   = self::CHUNK_SIZE;
        $locales     = self::LOCALES;
        $now         = now()->toDateTimeString();
        $translationsChunk = [];
        $valuesChunk       = [];
        $pivotChunk        = [];

        // Track the next auto-increment ID to avoid a SELECT after each chunk
        $translationId = 1;

        for ($i = 1; $i <= $total; $i++) {
            $key = 'key.' . $i . '.' . substr(md5((string) $i), 0, 8);

            $translationsChunk[] = [
                'key'        => $key,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            // 3 fixed locales per translation (en, fr, es)
            foreach (['en', 'fr', 'es'] as $locale) {
                $valuesChunk[] = [
                    'translation_id' => $translationId,
                    'locale'         => $locale,
                    'value'          => 'Translation ' . $i . ' (' . $locale . ')',
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ];
            }

            // Assign 2 random tags per translation
            $randomTagIds = array_slice(array_keys(array_flip($tagIds)), 0, 2);
            shuffle($randomTagIds);
            $assigned = array_slice($tagIds, 0, 2);
            foreach ($assigned as $tagId) {
                $pivotChunk[] = [
                    'translation_id' => $translationId,
                    'tag_id'         => $tagId,
                ];
            }

            $translationId++;

            if ($i % $chunkSize === 0) {
                DB::table('translations')->insert($translationsChunk);
                DB::table('translation_values')->insert($valuesChunk);
                DB::table('translation_tag')->insert($pivotChunk);

                $translationsChunk = [];
                $valuesChunk       = [];
                $pivotChunk        = [];

                if ($i % 10_000 === 0) {
                    $this->command->info("  Inserted {$i} / {$total}...");
                }
            }
        }

        // Flush remaining rows
        if (! empty($translationsChunk)) {
            DB::table('translations')->insert($translationsChunk);
            DB::table('translation_values')->insert($valuesChunk);
            DB::table('translation_tag')->insert($pivotChunk);
        }

        $this->command->info('Done! 100k translations seeded.');
    }
}
