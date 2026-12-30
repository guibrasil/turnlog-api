<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Empty without a picture. The picture itself is a file, on the profile-pictures disk. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('picture_version', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('picture_version');
        });
    }
};
