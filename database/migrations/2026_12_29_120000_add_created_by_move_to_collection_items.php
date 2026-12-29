<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Items already saved count as there before any move, so an undo never deletes them. */
    public function up(): void
    {
        Schema::table('collection_items', function (Blueprint $table): void {
            $table->boolean('created_by_move')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('collection_items', function (Blueprint $table): void {
            $table->dropColumn('created_by_move');
        });
    }
};
