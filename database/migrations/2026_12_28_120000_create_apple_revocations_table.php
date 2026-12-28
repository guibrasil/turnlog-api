<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('apple_revocations', function (Blueprint $table): void {
            $table->id();
            $table->string('apple_user_hash', 64)->index();
            $table->text('refresh_token');
            $table->dateTime('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('apple_revocations');
    }
};
