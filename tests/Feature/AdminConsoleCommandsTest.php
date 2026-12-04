<?php

namespace Tests\Feature;

use App\Access\Screens;
use App\Console\Commands\Admin\ResetPasswordCommand;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** The console's account commands (launch notes: mail is "log" only, so password resets run on the server). */
final class AdminConsoleCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_admin_makes_a_super_admin_who_must_set_up_two_factor(): void
    {
        $this->artisan('summit:create-admin', ['email' => 'Owner@Example.com', '--name' => 'Owner', '--generate' => true])
            ->expectsOutputToContain('Created owner@example.com (super_admin)')
            ->expectsOutputToContain('Temporary password (shown once; a new one is chosen at the first sign-in):')
            ->assertSuccessful();
        $user = User::query()->where('email', 'owner@example.com')->firstOrFail();
        $this->assertTrue($user->password_change_required, 'a generated password is temporary');
        $this->assertTrue($user->is_admin);
        $this->assertTrue($user->hasRole(Screens::SUPER_ADMIN));
        $this->assertTrue($user->canUsePanel());
        $this->assertTrue($user->requiresTwoFactor());
        $this->assertFalse($user->hasTwoFactor());
    }

    public function test_create_admin_refuses_an_existing_address_and_an_unknown_role(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);
        $this->artisan('summit:create-admin', ['email' => 'taken@example.com', '--generate' => true])->assertFailed();
        $this->artisan('summit:create-admin', ['email' => 'new@example.com', '--role' => 'owner', '--generate' => true])->assertFailed();
        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
    }

    public function test_reset_password_asks_twice_and_signs_the_user_out(): void
    {
        $user = User::factory()->create(['email' => 'admin@example.com', 'password' => 'old-password-123', 'remember_token' => 'remember-me']);
        $this->artisan('summit:reset-password', ['email' => 'admin@example.com'])
            ->expectsQuestion('New password (at least 12 characters)', 'a-new-password-2026')
            ->expectsQuestion('The same password again', 'a-new-password-2026')
            ->assertSuccessful();
        $user->refresh();
        $this->assertTrue(Hash::check('a-new-password-2026', $user->password));
        $this->assertFalse($user->password_change_required, 'a typed password is not temporary');
        $this->assertNotSame('remember-me', $user->remember_token);
        $this->assertDatabaseHas('activity_log', ['event' => 'password.reset', 'subject_id' => $user->id]);
        $this->assertStringNotContainsString('a-new-password-2026', (string) \DB::table('activity_log')->where('event', 'password.reset')->value('properties'));
    }

    public function test_reset_password_refuses_short_or_different_passwords_and_unknown_accounts(): void
    {
        $user = User::factory()->create(['email' => 'admin@example.com', 'password' => 'old-password-123']);
        $this->artisan('summit:reset-password', ['email' => 'admin@example.com'])
            ->expectsQuestion('New password (at least 12 characters)', 'short')->assertFailed();
        $this->artisan('summit:reset-password', ['email' => 'admin@example.com'])
            ->expectsQuestion('New password (at least 12 characters)', 'a-new-password-2026')
            ->expectsQuestion('The same password again', 'another-password-2026')->assertFailed();
        $this->artisan('summit:reset-password', ['email' => 'nobody@example.com', '--generate' => true])->assertFailed();
        $this->assertTrue(Hash::check('old-password-123', $user->refresh()->password));
        $this->assertSame(12, ResetPasswordCommand::MIN_LENGTH);
    }

    public function test_reset_two_factor_clears_the_authenticator_so_the_user_enrols_again(): void
    {
        $user = User::factory()->create(['email' => 'admin@example.com']);
        $user->forceFill(['app_authentication_secret' => 'SECRET', 'has_email_authentication' => true])->save();
        $this->assertTrue($user->hasTwoFactor());
        $this->artisan('summit:reset-password', ['email' => 'admin@example.com', '--generate' => true, '--reset-two-factor' => true])
            ->expectsOutputToContain('Two-factor was reset')->assertSuccessful();
        $this->assertFalse($user->refresh()->hasTwoFactor());
        $this->assertTrue($user->password_change_required, 'a generated password is temporary');
    }
}
