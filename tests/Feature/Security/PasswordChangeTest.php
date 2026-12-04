<?php

namespace Tests\Feature\Security;

use App\Access\RoleSync;
use App\Access\Screens;
use App\Filament\Pages\Auth\ChangePassword;
use App\Filament\Pages\Auth\SetUpTwoFactor;
use App\Models\User;
use Database\Seeders\ContentSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The first sign-in with a temporary password (the owner, 2026-12-04): "Choose a new password" before any other admin
 * page, then the two-factor set-up in the same sign-in (no "Set up later" then).
 */
final class PasswordChangeTest extends TestCase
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

    private function newAccount(): User
    {
        $user = User::factory()->create(['password' => 'Temporary1234567890']);
        $user->forceFill(['is_admin' => true, 'password_change_required' => true])->save();
        $user->syncRoles([Screens::SUPER_ADMIN]);

        return $user->refresh();
    }

    public function test_a_temporary_password_is_replaced_before_any_other_page_then_two_factor_is_set_up(): void
    {
        $user = $this->newAccount();
        $change = route(ChangePassword::ROUTE);
        $this->assertStringEndsWith('/admin/change-password', $change);

        foreach (['/admin', '/admin/pages', '/admin/profile', Filament::getSetUpRequiredMultiFactorAuthenticationUrl()] as $url) {
            $this->actingAs($user)->get($url)->assertRedirect($change);
        }
        $this->actingAs($user)->get($change)->assertOk()
            ->assertSee(__('admin_shell.change_password.title'))
            ->assertSee(__('admin_shell.change_password.intro'));

        // the rules: not the temporary password, 12 characters with letters and numbers, typed twice the same
        $page = Livewire::actingAs($user)->test(ChangePassword::class);
        $page->set('data.password', 'Temporary1234567890')->set('data.passwordConfirmation', 'Temporary1234567890')->call('save')->assertHasErrors(['data.password']);
        $page->set('data.password', 'short1')->set('data.passwordConfirmation', 'short1')->call('save')->assertHasErrors(['data.password']);
        $page->set('data.password', 'A-good-password-2026')->set('data.passwordConfirmation', 'Another-password-2026')->call('save')->assertHasErrors(['data.password']);
        $this->assertTrue($user->refresh()->password_change_required);

        $page->set('data.password', 'A-good-password-2026')->set('data.passwordConfirmation', 'A-good-password-2026')->call('save')
            ->assertHasNoErrors()->assertRedirect(Filament::getUrl());
        $user->refresh();
        $this->assertFalse($user->password_change_required);
        $this->assertTrue(Hash::check('A-good-password-2026', $user->password));
        $this->assertTrue(session(ChangePassword::FIRST_SIGN_IN));

        // next: the two-factor set-up, without "Set up later" in this first sign-in
        $setUp = Filament::getSetUpRequiredMultiFactorAuthenticationUrl();
        $this->actingAs($user)->get('/admin')->assertRedirect($setUp);
        $this->actingAs($user)->get($setUp)->assertOk()->assertDontSee(__('admin_shell.two_factor_setup.later'));
        Livewire::actingAs($user)->test(SetUpTwoFactor::class)->assertActionHidden('later');
        // the change page itself is not shown again
        $this->actingAs($user)->get($change)->assertRedirect();
    }

    public function test_an_account_without_a_temporary_password_never_sees_the_page(): void
    {
        $user = $this->newAccount();
        $user->forceFill(['password_change_required' => false])->save();
        $this->actingAs($user)->get('/admin')->assertRedirect(Filament::getSetUpRequiredMultiFactorAuthenticationUrl());
        $this->actingAs($user)->get(route(ChangePassword::ROUTE))->assertRedirect();
    }

    public function test_the_page_never_changes_the_password_of_an_account_without_a_temporary_one(): void
    {
        $user = $this->newAccount();
        $page = Livewire::actingAs($user)->test(ChangePassword::class);
        // the flag is cleared elsewhere (the password changed in another tab) while the page is open
        $user->forceFill(['password_change_required' => false])->save();
        $page->set('data.password', 'A-good-password-2026')->set('data.passwordConfirmation', 'A-good-password-2026')->call('save')->assertRedirect();
        $this->assertTrue(Hash::check('Temporary1234567890', $user->refresh()->password));
    }

    public function test_signing_out_stays_possible(): void
    {
        $user = $this->newAccount();
        $this->actingAs($user)->post('/admin/logout')->assertRedirect();
        $this->assertGuest();
    }
}
