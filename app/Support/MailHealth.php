<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Whether e-mail sending works (the owner, 2026-12-04: a failed e-mail never breaks the site; it is logged and the admin
 * shows a small warning). The last failure is kept in the cache (time, where it happened, a plain explanation) until an
 * e-mail goes out again (Illuminate\Mail\Events\MessageSent) or `summit:mail-test` succeeds. Recorded from: a queued
 * e-mail that failed for good (JobFailed), and an e-mail sent during a request (User::notify(): a sign-in code, a
 * password-reset link). Never the message, the recipient or a password.
 */
final class MailHealth
{
    public const KEY = 'summit.mail.last_failure';

    /**
     * Whether e-mail really goes out: a real mailer, not the log (production while MAIL_PASSWORD is empty, config/mail.php)
     * or the tests' array. "Forgot password?" and sign-in codes by e-mail are offered only then: with the log mailer
     * the link or the code would never arrive and the person could not sign in.
     */
    public static function sends(): bool
    {
        return ! in_array((string) config('mail.default'), ['log', 'array'], true);
    }

    public static function failed(Throwable $e, string $context): void
    {
        $failure = ['at' => now()->toIso8601String(), 'context' => $context, 'reason' => self::reason($e->getMessage())];
        rescue(fn () => Cache::forever(self::KEY, $failure), report: false);
        rescue(fn () => Log::error('E-mail could not be sent', ['context' => $context, 'reason' => $failure['reason'], 'exception' => $e::class, 'smtp' => self::code($e->getMessage())]), report: false);
    }

    public static function ok(): void
    {
        rescue(fn () => Cache::forget(self::KEY), report: false);
    }

    /** @return array{at: string, context: string, reason: string}|null */
    public static function lastFailure(): ?array
    {
        $failure = rescue(fn () => Cache::get(self::KEY), null, report: false);

        return is_array($failure) && isset($failure['at'], $failure['reason']) ? $failure : null;
    }

    /**
     * A plain explanation of an SMTP error (Microsoft 365 first), for the admin's warning and the mail test. A key of
     * lang/{en,ar,ru}/admin_shell.php mail.reasons.
     */
    public static function reason(string $message): string
    {
        $m = mb_strtolower($message);

        return match (true) {
            str_contains($m, 'smtpclientauthentication is disabled') || str_contains($m, '5.7.139') && str_contains($m, 'disabled') => 'smtp_auth_disabled',
            str_contains($m, 'security defaults') || str_contains($m, 'conditional access') => 'security_defaults',
            str_contains($m, '5.7.3') || str_contains($m, '535') || str_contains($m, 'authentication unsuccessful') || str_contains($m, 'failed to authenticate') => 'wrong_password',
            str_contains($m, '5.7.60') || str_contains($m, 'send as') || str_contains($m, 'sendasdenied') => 'from_not_allowed',
            str_contains($m, 'starttls') || str_contains($m, 'tls') && str_contains($m, 'not') => 'no_tls',
            str_contains($m, 'connection could not be established') || str_contains($m, 'timed out') || str_contains($m, 'timeout') || str_contains($m, 'getaddrinfo') => 'no_connection',
            str_contains($m, '5.4.') || str_contains($m, '550') || str_contains($m, '554') => 'rejected',
            default => 'other',
        };
    }

    /** The SMTP status code of a message (535, 5.7.139 …), for the log; null when there is none. */
    public static function code(string $message): ?string
    {
        return preg_match('/\b([45]\d\d(?:[ -][45]\.\d{1,3}\.\d{1,3})?)\b/', $message, $m) === 1 ? $m[1] : null;
    }
}
