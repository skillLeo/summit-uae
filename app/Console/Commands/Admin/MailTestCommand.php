<?php

namespace App\Console\Commands\Admin;

use App\Support\MailHealth;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends one test e-mail with the server's mail settings and says plainly whether it worked (the owner, 2026-12-04):
 *
 *   php artisan summit:mail-test you@example.com
 *
 * Exit 0 when the mail server accepted the message; 1 with the reason otherwise (for example "SMTP AUTH is disabled for
 * this mailbox"). With the log mailer (no SMTP yet, or MAIL_PASSWORD still empty) nothing is sent and it says so.
 * Never prints the password.
 */
final class MailTestCommand extends Command
{
    protected $signature = 'summit:mail-test {to : the address that receives the test e-mail}';

    protected $description = 'Send one test e-mail and report success or the reason it failed';

    /** Plain reasons for the console (MailHealth::reason() keys). */
    private const REASONS = [
        'smtp_auth_disabled' => 'SMTP AUTH is disabled for this mailbox. In Microsoft 365 admin: Users > Active users > the mailbox > Mail > Manage email apps > tick "Authenticated SMTP", then wait up to an hour.',
        'security_defaults' => 'Microsoft 365 "security defaults" (or a Conditional Access policy) block SMTP sign-in. The client\'s IT person must allow SMTP AUTH for this mailbox, or we switch to Microsoft Graph (launch checklist 3.4).',
        'wrong_password' => 'The mailbox refused the user name or password (535 5.7.3). Check MAIL_USERNAME and MAIL_PASSWORD (an app password if the mailbox uses MFA).',
        'from_not_allowed' => 'The mailbox may not send as MAIL_FROM_ADDRESS (5.7.60). Use the same address as MAIL_USERNAME.',
        'no_tls' => 'The server did not offer STARTTLS. Check MAIL_HOST=smtp.office365.com and MAIL_PORT=587.',
        'no_connection' => 'The mail server could not be reached (timeout or DNS). Check MAIL_HOST and MAIL_PORT, and that the host allows outgoing connections on port 587.',
        'rejected' => 'The mail server refused the message.',
        'other' => 'See the error above.',
    ];

    public function handle(): int
    {
        $to = trim((string) $this->argument('to'));
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->error('Not a valid e-mail address.');

            return self::FAILURE;
        }

        $mailer = (string) config('mail.default');
        $this->line(sprintf('Mailer: %s · host %s:%s · user %s · from %s · STARTTLS required: %s',
            $mailer, (string) config('mail.mailers.smtp.host'), (string) config('mail.mailers.smtp.port'),
            (string) (config('mail.mailers.smtp.username') ?: '-'), (string) config('mail.from.address'),
            config('mail.mailers.smtp.require_tls') ? 'yes' : 'no'));

        if ($mailer === 'log' || $mailer === 'array') {
            $configured = (string) config('mail.requested', $mailer);
            $this->warn('Not sent: e-mails are written to the log ('.($configured === 'smtp' ? 'MAIL_MAILER=smtp but MAIL_PASSWORD is empty' : 'MAIL_MAILER='.$configured).'). Add the settings to .env, then run php artisan config:cache.');

            return self::FAILURE;
        }

        try {
            Mail::raw('This is a test e-mail from the Summit Legal Consultancy website ('.config('app.url').'). If you can read it, e-mail sending works.', function ($message) use ($to): void {
                $message->to($to)->subject('Summit website: mail test');
            });
        } catch (Throwable $e) {
            MailHealth::failed($e, 'mail-test');
            $reason = MailHealth::reason($e->getMessage());
            $this->error('Failed: '.self::REASONS[$reason]);
            $this->line('Server said: '.mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()) ?? '', 0, 300));

            return self::FAILURE;
        }

        MailHealth::ok();
        $this->info("Sent: the mail server accepted the message for {$to}. Check that inbox (and its junk folder).");

        return self::SUCCESS;
    }
}
