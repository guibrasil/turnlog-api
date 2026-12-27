<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('releases', function (Blueprint $table): void {
            $table->unsignedBigInteger('master_id')->nullable();
            $table->string('label')->nullable();
            $table->string('catalog_number')->nullable();
            $table->string('country')->nullable();
            $table->string('format')->nullable();
            $table->json('genres')->nullable();
            $table->json('styles')->nullable();
            $table->string('sort_artist')->nullable();
            $table->string('sort_title')->nullable();
        });

        Schema::table('collection_items', function (Blueprint $table): void {
            $table->timestamp('wishlisted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('collection_items', function (Blueprint $table): void {
            $table->dropColumn('wishlisted_at');
        });

        Schema::table('releases', function (Blueprint $table): void {
            $table->dropColumn([
                'master_id',
                'label',
                'catalog_number',
                'country',
                'format',
                'genres',
                'styles',
                'sort_artist',
                'sort_title',
            ]);
        });
    }
};
