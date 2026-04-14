<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('translation_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('translation_id')
                ->constrained('translations')
                ->cascadeOnDelete();
            $table->string('locale', 10);
            $table->text('value');
            $table->timestamps();

            $table->index('translation_id', 'idx_tv_translation_id');
            $table->index('locale', 'idx_tv_locale');
            $table->unique(['translation_id', 'locale'], 'uq_tv_translation_locale');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('translation_values');
    }
};
