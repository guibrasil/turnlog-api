<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('weekly_picks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('collection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('collection_item_id')->constrained()->cascadeOnDelete();
            $table->date('week_of');
            $table->timestamps();

            $table->unique(['collection_id', 'week_of']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weekly_picks');
    }
};
