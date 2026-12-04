<?php

namespace Tests\Feature\Security;

use App\Access\RoleSync;
use App\Access\Screens;
use App\Filament\Http\Middleware\EnsureTwoFactor;
use App\Filament\Pages\Auth\SetUpTwoFactor;
use App\Models\User;
use App\Support\MailHealth;
use Database\Seeders\ContentSeeder;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Security (docs/briefs/design-2.1-and-admin-cms.md §12.2, §14.2 "Security"): two-factor authentication is required for
 * the super admin and the admin and optional for the other roles; a password alone never signs a two-factor user in;
 * deactivated, role-less and demo users cannot use the panel; admin passwords follow the rules.
 */
final class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContentSeeder::class);
        $this->withoutVite();
        RoleSync::run();
        Filament::setCurrentPanel('admin');
    }

    protected function tearDown(): void
    {
        Livewire::flushState();
        parent::tearDown();
    }

    private function staff(string $role, bool $twoFactor): User
    {
        // a new user per request: the session must not carry the previous user's password hash (AuthenticateSession)
        $this->flushSession();
        $user = User::factory()->create(['password' => 'correct-horse-12']);
        $user->forceFill(['is_admin' => true])->save();
        $user->syncRoles([$role]);
        if ($twoFactor) {
            $user->forceFill(['app_authentication_secret' => app(AppAuthentication::class)->generateSecret()])->save();
        }

        return $user->refresh();
    }

    public function test_super_admin_and_admin_must_set_up_two_factor_before_any_screen(): void
    {
        $setUp = Filament::getSetUpRequiredMultiFactorAuthenticationUrl();
        foreach ([Screens::SUPER_ADMIN, Screens::ADMIN] as $role) {
            $user = $this->staff($role, false);
            $this->actingAs($user)->get('/admin')->assertRedirect($setUp);
            $this->actingAs($user)->get('/admin/requests')->assertRedirect($setUp);
            $this->assertTrue($user->requiresTwoFactor());
        }
    }

    public function test_set_up_later_lets_them_in_for_this_sign_in_only(): void
    {
        $setUp = Filament::getSetUpRequiredMultiFactorAuthenticationUrl();
        $user = $this->staff(Screens::SUPER_ADMIN, false);

        $this->actingAs($user)->get($setUp)->assertOk()->assertSee(__('admin_shell.two_factor_setup.later'));
        Livewire::actingAs($user)->test(SetUpTwoFactor::class)
            ->callAction('later')
            ->assertRedirect();
        $this->assertTrue(session(EnsureTwoFactor::SKIPPED));
        $this->actingAs($user)->get('/admin')->assertOk();
        $this->actingAs($user)->get('/admin/pages')->assertOk(); // (the requests inbox is hidden since client PDF item 7)

        // the next sign-in asks again
        event(new \Illuminate\Auth\Events\Login('web', $user, false));
        $this->actingAs($user)->get('/admin')->assertRedirect($setUp);
    }

    public function test_with_two_factor_set_up_they_get_in(): void
    {
        $this->actingAs($this->staff(Screens::SUPER_ADMIN, true))->get('/admin')->assertOk();
        $this->actingAs($this->staff(Screens::ADMIN, true))->get('/admin')->assertOk();
    }

    public function test_other_roles_may_work_without_two_factor(): void
    {
        foreach ([Screens::EDITOR, Screens::CASE_HANDLER, Screens::VIEWER] as $role) {
            $user = $this->staff($role, false);
            $this->assertFalse($user->requiresTwoFactor());
            $this->actingAs($user)->get('/admin')->assertOk();
        }
    }

    public function test_a_password_alone_does_not_sign_in_a_two_factor_user(): void
    {
        $user = $this->staff(Screens::SUPER_ADMIN, true);

        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'correct-horse-12'])
            ->call('authenticate')
            ->assertSee('one-time-code', false);

        $this->assertGuest();
    }

    public function test_deactivated_role_less_and_demo_users_cannot_use_the_panel(): void
    {
        $deactivated = $this->staff(Screens::EDITOR, false);
        $deactivated->forceFill(['deactivated_at' => now()])->save();
        $this->actingAs($deactivated)->get('/admin')->assertForbidden();

        $this->flushSession();
        $roleless = User::factory()->create();
        $roleless->forceFill(['is_admin' => true])->save();
        $this->actingAs($roleless)->get('/admin')->assertForbidden();

        $demo = $this->staff(Screens::EDITOR, false);
        $demo->forceFill(['is_demo' => true])->save();
        $this->actingAs($demo)->get('/admin')->assertForbidden();
    }

    public function test_admin_passwords_need_twelve_characters_with_letters_and_digits(): void
    {
        $rule = Password::default();
        $this->assertTrue(validator(['p' => 'short1'], ['p' => [$rule]])->fails());
        $this->assertTrue(validator(['p' => 'onlylettersssss'], ['p' => [$rule]])->fails());
        $this->assertFalse(validator(['p' => 'letters-and-1234'], ['p' => [$rule]])->fails());
    }

    public function test_the_login_is_rate_limited(): void
    {
        $user = $this->staff(Screens::EDITOR, false);
        $component = Livewire::test(Login::class);
        foreach (range(1, 5) as $i) {
            $component->fillForm(['email' => $user->email, 'password' => 'wrong-password-1'])->call('authenticate');
        }
        $component->fillForm(['email' => $user->email, 'password' => 'correct-horse-12'])->call('authenticate');

        $this->assertGuest();
    }

    public function test_the_email_code_is_offered_for_a_new_set_up_only_when_email_really_goes_out(): void
    {
        // the tests' array mailer, like production's log mailer while MAIL_PASSWORD is empty: the code would never arrive
        $this->assertFalse(MailHealth::sends());
        $setUp = Filament::getSetUpRequiredMultiFactorAuthenticationUrl();
        $app = __('filament-panels::auth/multi-factor/app/provider.management_schema.actions.label');
        $email = __('filament-panels::auth/multi-factor/email/provider.management_schema.actions.label');
        $user = $this->staff(Screens::SUPER_ADMIN, false);
        $this->actingAs($user)->get($setUp)->assertOk()->assertSee($app, false)->assertDontSee($email, false);
        // no empty row is left where the e-mail method would be
        $this->assertCount(1, Livewire::test(SetUpTwoFactor::class)->instance()->getMultiFactorAuthenticationContentComponent()->getDefaultChildComponents());

        config(['mail.default' => 'smtp']);
        $this->assertTrue(MailHealth::sends());
        $this->actingAs($user)->get($setUp)->assertOk()->assertSee($email, false);
        $this->assertCount(2, Livewire::test(SetUpTwoFactor::class)->instance()->getMultiFactorAuthenticationContentComponent()->getDefaultChildComponents());
    }

    public function test_whoever_already_uses_email_codes_is_still_asked_for_one_when_email_is_down(): void
    {
        // fails closed: still enrolled, no way to the set-up page with a password alone, and the code is asked for
        $user = $this->staff(Screens::SUPER_ADMIN, false);
        $user->forceFill(['has_email_authentication' => true])->save();
        $this->assertTrue($user->refresh()->hasTwoFactor());
        $this->assertArrayHasKey('email_code', Filament::getPanel('admin')->getMultiFactorAuthenticationProviders());
        $this->flushSession();
        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'correct-horse-12'])
            ->call('authenticate');
        $this->assertGuest();
    }
}
