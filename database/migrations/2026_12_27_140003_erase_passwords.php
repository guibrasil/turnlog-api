<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Collectors now sign in with a code, so nothing needs the old password hashes.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->update(['password' => null]);
    }

    /** The passwords can't be brought back. */
    public function down(): void {}
};
