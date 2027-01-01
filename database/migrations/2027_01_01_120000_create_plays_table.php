<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plays', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('collection_item_id')->constrained()->cascadeOnDelete();
            $table->uuid('idempotency_key');
            // Not a timestamp, which some MySQL versions change on every update.
            $table->dateTime('played_at');

            $table->unique(['collection_item_id', 'idempotency_key']);
            $table->index(['collection_item_id', 'played_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plays');
    }
};
