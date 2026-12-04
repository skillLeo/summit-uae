<?php

namespace App\Console\Commands\Admin;

use App\Models\User;
use App\Support\ActivityLogging;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Sets a new password for an admin account from the server's console, for when e-mail cannot deliver a reset link (the
 * mailer is "log" until SMTP is set up) or nobody can sign in. Run by whoever has SSH access to the server:
 *
 *   php artisan summit:reset-password admin@example.com                 asks for the new password twice (hidden)
 *   php artisan summit:reset-password admin@example.com --generate      prints a random password once
 *   php artisan summit:reset-password admin@example.com --reset-two-factor
 *                                                                       also clears the authenticator app and e-mail codes:
 *                                                                       the user sets up two-factor again at the next sign-in
 *
 * The user is signed out everywhere (remember token and stored sessions). The activity log records the reset without
 * the password. Exit 1 when the account does not exist or the password is too short.
 */
final class ResetPasswordCommand extends Command
{
    protected $signature = 'summit:reset-password
        {email : the account\'s e-mail address}
        {--generate : print a random password once instead of asking}
        {--reset-two-factor : clear the two-factor setup (the user enrols again at the next sign-in)}';

    protected $description = 'Set a new password for an admin account (and optionally reset its two-factor setup)';

    public const MIN_LENGTH = 12;

    public function handle(): int
    {
        $user = User::query()->where('email', mb_strtolower(trim((string) $this->argument('email'))))->first();
        if ($user === null) {
            $this->error('No account with this e-mail address.');

            return self::FAILURE;
        }

        $password = self::password($this);
        if ($password === null) {
            return self::FAILURE;
        }

        // a generated password is temporary: the next sign-in asks for a new one
        $user->forceFill(['password' => $password, 'remember_token' => Str::random(60), 'password_change_required' => (bool) $this->option('generate')]);
        $twoFactor = (bool) $this->option('reset-two-factor');
        if ($twoFactor) {
            $user->forceFill(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null, 'has_email_authentication' => false]);
        }
        $user->save();
        self::signOut($user);
        ActivityLogging::console('password.reset', $user, ['two_factor_reset' => $twoFactor]);

        $this->info("New password set for {$user->email}.".($twoFactor ? ' Two-factor was reset: it is set up again at the next sign-in.' : ''));
        if ($this->option('generate')) {
            $this->line('Temporary password (shown once; a new one is chosen at the next sign-in): '.$password);
        }
        if ($user->deactivated_at !== null) {
            $this->warn('This account is deactivated: it still cannot sign in.');
        }

        return self::SUCCESS;
    }

    /** The new password: generated (--generate) or typed twice; null after an error message. */
    public static function password(Command $command): ?string
    {
        if ($command->option('generate')) {
            return Str::password(20, symbols: false);
        }
        if (! $command->input->isInteractive()) {
            $command->error('Run it in a terminal to type the password, or add --generate.');

            return null;
        }
        $password = (string) $command->secret('New password (at least '.self::MIN_LENGTH.' characters)');
        if (mb_strlen($password) < self::MIN_LENGTH) {
            $command->error('The password must have at least '.self::MIN_LENGTH.' characters.');

            return null;
        }
        if ($password !== (string) $command->secret('The same password again')) {
            $command->error('The two passwords are not the same.');

            return null;
        }

        return $password;
    }

    /** Ends the user's stored sessions (database sessions; file sessions end with the new remember token's next check). */
    public static function signOut(User $user): void
    {
        if (config('session.driver') === 'database' && Schema::hasTable((string) config('session.table', 'sessions'))) {
            DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();
        }
    }
}
