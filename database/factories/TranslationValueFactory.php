<?php

namespace Database\Factories;

use App\Models\TranslationValue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TranslationValue>
 */
class TranslationValueFactory extends Factory
{
    protected $model = TranslationValue::class;

    private const LOCALES = ['en', 'fr', 'es', 'de', 'ar'];

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'locale' => $this->faker->randomElement(self::LOCALES),
            'value'  => $this->faker->sentence(),
        ];
    }
}
