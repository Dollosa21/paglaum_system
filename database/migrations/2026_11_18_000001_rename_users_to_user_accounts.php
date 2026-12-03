<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && ! Schema::hasTable('user_accounts')) {
            Schema::rename('users', 'user_accounts');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('user_accounts') && ! Schema::hasTable('users')) {
            Schema::rename('user_accounts', 'users');
        }
    }
};
