<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pokemon_tcg_user_collections', function (Blueprint $table) {
            $table->id();

            /*
            |--------------------------------------------------------------------------
            | Relationships
            |--------------------------------------------------------------------------
            */

            $table->foreignId('user_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('card_id')
                ->constrained('pokemon_tcg_cards')
                ->cascadeOnDelete();

            /*
            |--------------------------------------------------------------------------
            | Card Variant
            |--------------------------------------------------------------------------
            */

            $table->string('variant_key', 50);

            /*
            |--------------------------------------------------------------------------
            | Collection
            |--------------------------------------------------------------------------
            */

            $table->unsignedInteger('quantity')->default(1);

            $table->timestamps();

            /*
            |--------------------------------------------------------------------------
            | Indexes
            |--------------------------------------------------------------------------
            */

            $table->unique(
                ['user_id', 'card_id', 'variant_key'],
                'pokemon_tcg_user_collection_unique'
            );

            $table->index(['user_id', 'card_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pokemon_tcg_user_collections');
    }
};