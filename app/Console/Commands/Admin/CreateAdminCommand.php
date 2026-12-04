<?php

namespace App\Console\Commands\Admin;

use App\Access\RoleSync;
use App\Access\Screens;
use App\Models\User;
use App\Support\ActivityLogging;
use Illuminate\Console\Command;

/**
 * Creates a staff account from the server's console: the first super admin of a new installation, or an account when
 * no super admin can sign in. Accounts are otherwise managed on the admin's Users screen.
 *
 *   php artisan summit:create-admin owner@example.com --name="Owner"                 super admin, password asked twice
 *   php artisan summit:create-admin editor@example.com --name="Editor" --role=editor --generate
 *
 * is_admin is set here (never through a form), the roles exist first (App\Access\RoleSync, idempotent). A generated
 * password is temporary: the first sign-in asks for a new one (users.password_change_required). A super admin or admin
 * then sets up two-factor in the same sign-in. An existing address is refused: use summit:reset-password.
 */
final class CreateAdminCommand extends Command
{
    protected $signature = 'summit:create-admin
        {email : the e-mail address to sign in with}
        {--name= : the name shown in the admin (default: the part before the @)}
        {--role=super_admin : super_admin, admin, editor, case_handler or viewer}
        {--generate : print a random password once instead of asking}';

    protected $description = 'Create an admin account with a role (the first super admin of a new installation)';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Not a valid e-mail address.');

            return self::FAILURE;
        }
        if (User::query()->where('email', $email)->exists()) {
            $this->error('An account with this address exists: use php artisan summit:reset-password '.$email);

            return self::FAILURE;
        }
        $role = (string) $this->option('role');
        $roles = [Screens::SUPER_ADMIN, Screens::ADMIN, Screens::EDITOR, Screens::CASE_HANDLER, Screens::VIEWER];
        if (! in_array($role, $roles, true)) {
            $this->error('Unknown role. One of: '.implode(', ', $roles));

            return self::FAILURE;
        }
        $password = ResetPasswordCommand::password($this);
        if ($password === null) {
            return self::FAILURE;
        }

        RoleSync::run();
        $user = new User;
        $user->forceFill([
            'name' => trim((string) ($this->option('name') ?: strstr($email, '@', true))),
            'email' => $email,
            'password' => $password,
            'is_admin' => true,
            'email_verified_at' => now(),
            // a generated password is temporary: the admin asks for a new one at the first sign-in
            'password_change_required' => (bool) $this->option('generate'),
        ])->save();
        $user->assignRole($role);
        ActivityLogging::console('user.created', $user, ['role' => $role]);

        $this->info("Created {$email} ({$role}).".(in_array($role, Screens::TWO_FACTOR_ROLES, true) ? ' Two-factor is set up at the first sign-in.' : ''));
        if ($this->option('generate')) {
            $this->line('Temporary password (shown once; a new one is chosen at the first sign-in): '.$password);
        }

        return self::SUCCESS;
    }
}
