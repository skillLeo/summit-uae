<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * users.password_change_required: set when an account is given a temporary password from the console
 * (summit:create-admin, summit:reset-password with --generate); the admin then asks for a new password before
 * anything else (App\Filament\Http\Middleware\EnsurePasswordChanged, App\Filament\Pages\Auth\ChangePassword).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'password_change_required')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('password_change_required')->default(false)->after('password');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'password_change_required')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('password_change_required');
            });
        }
    }
};
