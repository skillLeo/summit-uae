<?php

namespace Tests\Feature;

use App\Access\RoleSync;
use App\Access\Screens;
use App\Models\User;
use App\Support\MailHealth;
use Database\Seeders\ContentSeeder;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Email\Notifications\VerifyEmailAuthentication;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

/**
 * E-mail (the owner, 2026-12-04): SMTP settings that wait for their password, `summit:mail-test`, and a failed e-mail
 * that never breaks the site (logged, a small warning in the admin).
 */
final class MailHealthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget(MailHealth::KEY);
    }

    /** config/mail.php read again with these environment values. */
    private function mailConfig(array $env): array
    {
        $keep = [];
        foreach ($env as $key => $value) {
            $keep[$key] = $_SERVER[$key] ?? null;
            $_SERVER[$key] = $value;
            $_ENV[$key] = $value;
        }
        try {
            return require config_path('mail.php');
        } finally {
            foreach ($keep as $key => $value) {
                if ($value === null) {
                    unset($_SERVER[$key], $_ENV[$key]);
                } else {
                    $_SERVER[$key] = $_ENV[$key] = $value;
                }
            }
        }
    }

    public function test_the_microsoft_365_settings_wait_for_their_password(): void
    {
        $settings = ['MAIL_MAILER' => 'smtp', 'MAIL_HOST' => 'smtp.office365.com', 'MAIL_PORT' => '587', 'MAIL_ENCRYPTION' => 'tls', 'MAIL_USERNAME' => 'info@summitlegaluae.com', 'MAIL_PASSWORD' => ''];
        $waiting = $this->mailConfig($settings);
        $this->assertSame('log', $waiting['default'], 'no password yet: still the log');
        $this->assertSame('smtp', $waiting['requested']);

        $ready = $this->mailConfig(['MAIL_PASSWORD' => 'secret'] + $settings);
        $this->assertSame('smtp', $ready['default']);
        $this->assertTrue($ready['mailers']['smtp']['require_tls'], 'STARTTLS required');
        $this->assertSame(587, (int) $ready['mailers']['smtp']['port']);
        $this->assertSame(15, $ready['mailers']['smtp']['timeout']);
    }

    public function test_microsoft_365_errors_get_a_plain_reason(): void
    {
        $this->assertSame('smtp_auth_disabled', MailHealth::reason('Expected response code "235" but got code "535", with message "535 5.7.139 Authentication unsuccessful, SmtpClientAuthentication is disabled for the Mailbox."'));
        $this->assertSame('security_defaults', MailHealth::reason('535 5.7.139 Authentication unsuccessful, user is locked by your organization\'s security defaults policy.'));
        $this->assertSame('wrong_password', MailHealth::reason('535 5.7.3 Authentication unsuccessful [AM0PR10CA0012.EURPRD10.PROD.OUTLOOK.COM]'));
        $this->assertSame('from_not_allowed', MailHealth::reason('554 5.2.252 SendAsDenied; info@summitlegaluae.com not allowed to send as other@example.com'));
        $this->assertSame('no_connection', MailHealth::reason('Connection could not be established with host "smtp.office365.com:587": stream_socket_client(): Connection timed out'));
        $this->assertSame('other', MailHealth::reason('Something unexpected'));
        $this->assertSame('535 5.7.3', MailHealth::code('535 5.7.3 Authentication unsuccessful'));
    }

    public function test_mail_test_reports_the_log_and_a_server_that_cannot_be_reached(): void
    {
        config(['mail.default' => 'log', 'mail.requested' => 'smtp']);
        $this->artisan('summit:mail-test', ['to' => 'owner@example.com'])
            ->expectsOutputToContain('MAIL_MAILER=smtp but MAIL_PASSWORD is empty')->assertFailed();
        $this->artisan('summit:mail-test', ['to' => 'not-an-address'])->assertFailed();

        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 2, 'mail.mailers.smtp.password' => 'x']);
        $this->artisan('summit:mail-test', ['to' => 'owner@example.com'])
            ->expectsOutputToContain('Failed: The mail server could not be reached')->assertFailed();
        $this->assertSame('no_connection', MailHealth::lastFailure()['reason'] ?? null);
    }

    public function test_a_failed_e_mail_never_breaks_a_request_and_the_admin_shows_a_warning(): void
    {
        $this->seed(ContentSeeder::class);
        $this->withoutVite();
        RoleSync::run();
        Filament::setCurrentPanel('admin');
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 2, 'mail.mailers.smtp.password' => 'x']);

        $owner = User::factory()->create(['password' => 'correct-horse-12']);
        $owner->forceFill(['is_admin' => true, 'app_authentication_secret' => app(AppAuthentication::class)->generateSecret()])->save();
        $owner->syncRoles([Screens::SUPER_ADMIN]);

        // a sign-in code e-mail during a request: no exception, recorded
        $owner->notify(new VerifyEmailAuthentication('123456', 10));
        $this->assertSame('no_connection', MailHealth::lastFailure()['reason'] ?? null);

        $this->actingAs($owner)->get('/admin')->assertOk()
            ->assertSee('data-mail-warning', false)
            ->assertSee(__('admin_shell.mail.reasons.no_connection'));

        // an editor does not see it
        $editor = User::factory()->create(['password' => 'correct-horse-12']);
        $editor->forceFill(['is_admin' => true])->save();
        $editor->syncRoles([Screens::EDITOR]);
        $this->flushSession();
        $this->actingAs($editor)->get('/admin')->assertOk()->assertDontSee('data-mail-warning', false);

        // a sent e-mail clears it
        MailHealth::ok();
        $this->flushSession();
        $this->actingAs($owner)->get('/admin')->assertOk()->assertDontSee('data-mail-warning', false);
    }

    public function test_a_queued_e_mail_that_failed_for_good_is_recorded(): void
    {
        $job = Mockery::mock(\Illuminate\Contracts\Queue\Job::class);
        $job->shouldReceive('payload')->andReturn(['displayName' => 'App\\Mail\\RequestsDigest']);
        event(new JobFailed('database', $job, new TransportException('535 5.7.139 Authentication unsuccessful, SmtpClientAuthentication is disabled for the Mailbox.')));
        $this->assertSame(['context' => 'RequestsDigest', 'reason' => 'smtp_auth_disabled'], array_intersect_key(MailHealth::lastFailure() ?? [], ['context' => 1, 'reason' => 1]));

        // another job's failure is not an e-mail problem
        Cache::forget(MailHealth::KEY);
        $other = Mockery::mock(\Illuminate\Contracts\Queue\Job::class);
        $other->shouldReceive('payload')->andReturn(['displayName' => 'App\\Jobs\\Something']);
        event(new JobFailed('database', $other, new \RuntimeException('boom')));
        $this->assertNull(MailHealth::lastFailure());
    }

    public function test_forgot_password_answers_the_same_for_an_unknown_address(): void
    {
        $this->seed(ContentSeeder::class);
        $this->withoutVite();
        Filament::setCurrentPanel('admin');
        $page = new class extends \App\Filament\Pages\Auth\RequestPasswordReset
        {
            public function notice(string $status): ?string
            {
                return $this->getFailureNotification($status)?->getTitle();
            }

            public function sent(): ?string
            {
                return $this->getSentNotification(\Illuminate\Support\Facades\Password::RESET_LINK_SENT)?->getTitle();
            }

            public function __construct()
            {
                $this->form = new class
                {
                    public function fill(): void {}
                };
            }
        };
        $this->assertSame($page->sent(), $page->notice(\Illuminate\Support\Facades\Password::INVALID_USER));
        $this->assertSame($page->sent(), $page->notice(\Illuminate\Support\Facades\Password::RESET_THROTTLED));
    }

    public function test_forgot_password_shows_only_when_e_mail_really_goes_out(): void
    {
        $this->assertSame([null, null], (function () {
            config(['mail.default' => 'log']);

            return \App\Providers\Filament\AdminPanelProvider::passwordResetActions();
        })());
        config(['mail.default' => 'smtp']);
        $this->assertSame(\App\Filament\Pages\Auth\RequestPasswordReset::class, \App\Providers\Filament\AdminPanelProvider::passwordResetActions()[0]);
        config(['mail.default' => 'log']);
        $this->withoutVite();
        $this->get('/admin/login')->assertOk()->assertDontSee('password-reset/request', false);
    }
}
