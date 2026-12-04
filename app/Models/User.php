<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Access\Screens;
use App\Support\MailHealth;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\Email\Concerns\InteractsWithEmailAuthentication;
use Filament\Auth\MultiFactor\Email\Contracts\HasEmailAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * @property bool $is_admin only these users may open the internal admin panel (/admin)
 * @property string|null $admin_locale en | ar | ru: the admin interface language this user chose
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasEmailAuthentication
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, InteractsWithEmailAuthentication, Notifiable;

    protected string $guard_name = 'web';

    /** Admin interface languages (lang/{en,ar,ru}/admin.php); Arabic switches the panel to RTL. */
    public const ADMIN_LOCALES = ['en', 'ar', 'ru'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'is_demo' => 'boolean',
            'password_change_required' => 'boolean',
            'last_login_at' => 'datetime',
            'deactivated_at' => 'datetime',
        ];
    }

    /**
     * The admin panel is internal: only users flagged is_admin (set from the console, never through a
     * form or mass assignment) may open it. Everyone else is refused with 403 after signing in.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin' && $this->canUsePanel();
    }

    /**
     * Staff who may use the admin (docs/briefs/design-2.1-and-admin-cms.md §12): flagged is_admin, not deactivated,
     * holding a role (App\Access\Screens). Demo users never sign in.
     */
    public function canUsePanel(): bool
    {
        return $this->is_admin === true && $this->deactivated_at === null && $this->is_demo !== true && $this->roles->isNotEmpty();
    }

    /**
     * Notifications sent during a request (a sign-in code, a password-reset link): a mail server that fails never breaks
     * the page. The failure is logged and the admin shows a warning (App\Support\MailHealth); anything else is thrown.
     *
     * @param  mixed  $instance
     */
    public function notify($instance): void
    {
        try {
            app(Dispatcher::class)->send($this, $instance);
        } catch (TransportExceptionInterface $e) {
            MailHealth::failed($e, class_basename($instance));
        }
    }

    /** Super admin and admin must use two-factor authentication (§12.2). */
    public function requiresTwoFactor(): bool
    {
        return $this->hasAnyRole(Screens::TWO_FACTOR_ROLES);
    }

    /** An e-mail code counts only while e-mail goes out (the e-mail method is not offered otherwise, AdminPanelProvider). */
    public function hasTwoFactor(): bool
    {
        return filled($this->app_authentication_secret) || ($this->has_email_authentication === true && MailHealth::sends());
    }
}
