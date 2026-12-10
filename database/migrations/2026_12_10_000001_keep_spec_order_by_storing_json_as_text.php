<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MySQL's JSON type re-sorts object keys (shortest first), so the spec
 * labels and highlights came out as "Pin, RAM, Chip..." instead of the
 * order they were written in. A text column keeps the JSON exactly as
 * saved; the models' 'array' cast reads it the same way. Rows already
 * stored on MySQL keep their re-sorted order until they are saved again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->longText('specifications')->nullable()->change();
            $table->longText('spec_highlights')->nullable()->change();
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->longText('faqs')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('specifications')->nullable()->change();
            $table->json('spec_highlights')->nullable()->change();
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->json('faqs')->nullable()->change();
        });
    }
};
