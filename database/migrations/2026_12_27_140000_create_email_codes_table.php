<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_codes', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->unique();
            $table->string('code_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            // Some MySQL and MariaDB setups reset the first timestamp column on every update, so these are dateTime.
            $table->dateTime('expires_at')->index();
            $table->dateTime('used_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_codes');
    }
};
