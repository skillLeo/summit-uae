<?php

namespace App\Filament\Pages\Auth;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Pages\SimplePage;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use SensitiveParameter;

/**
 * "Choose a new password": the first page after signing in with a temporary password (users.password_change_required;
 * App\Filament\Http\Middleware\EnsurePasswordChanged sends the user here). The new password follows the admin's rules
 * (Password::defaults(): 12 characters, letters and numbers) and must differ from the temporary one. Saved, the flag is
 * cleared, the session keeps the new password hash (no sign-out) and the user goes on, to the two-factor set-up first
 * when the role requires it; on that first sign-in "Set up later" is not offered (SetUpTwoFactor, FIRST_SIGN_IN).
 */
class ChangePassword extends SimplePage
{
    public const ROUTE = 'filament.admin.auth.change-password';

    /** Set in the session once the temporary password is replaced: two-factor is then set up in the same sign-in. */
    public const FIRST_SIGN_IN = 'summit.first_sign_in';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function routes(): void
    {
        Route::get('change-password', static::class)->name('auth.change-password');
    }

    public function mount(): void
    {
        $user = Filament::auth()->user();
        if (! $user instanceof User || $user->password_change_required !== true) {
            redirect()->intended(Filament::getUrl());

            return;
        }
        $this->form->fill();
    }

    public function getTitle(): string|Htmlable
    {
        return (string) __('admin_shell.change_password.title');
    }

    public function getHeading(): string|Htmlable|null
    {
        return (string) __('admin_shell.change_password.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return (string) __('admin_shell.change_password.intro');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('password')
                    ->label((string) __('admin_shell.change_password.new'))
                    ->helperText((string) __('admin_shell.change_password.rules'))
                    ->password()
                    ->revealable(filament()->arePasswordsRevealable())
                    ->autocomplete('new-password')
                    ->required()
                    ->rule(Password::default())
                    ->rule(fn () => function (string $attribute, #[SensitiveParameter] mixed $value, \Closure $fail): void {
                        $user = Filament::auth()->user();
                        if ($user instanceof User && is_string($value) && Hash::check($value, $user->getAuthPassword())) {
                            $fail((string) __('admin_shell.change_password.not_same'));
                        }
                    })
                    ->same('passwordConfirmation'),
                TextInput::make('passwordConfirmation')
                    ->label((string) __('admin_shell.change_password.again'))
                    ->password()
                    ->revealable(filament()->arePasswordsRevealable())
                    ->autocomplete('new-password')
                    ->required()
                    ->dehydrated(false),
            ])
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label((string) __('admin_shell.change_password.save'))->submit('save'),
                    ])->fullWidth(),
                ]),
        ]);
    }

    public function save(): void
    {
        $user = Filament::auth()->user();
        // Only an account with a temporary password, read again from the database (never the component's state): this
        // page changes a password without asking for the current one.
        if (! $user instanceof User || $user->fresh()?->password_change_required !== true) {
            $this->redirect(Filament::getUrl());

            return;
        }
        $data = $this->form->getState();
        $user->forceFill(['password' => (string) $data['password'], 'password_change_required' => false, 'remember_token' => Str::random(60)])->save();
        // Other sessions of the account end (database sessions); this one stays signed in.
        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->getKey())->where('id', '!=', session()->getId())->delete();
        }
        // AuthenticateSession compares the session's password hash with the user's: keep this session signed in.
        session()->put('password_hash_'.Filament::getAuthGuard(), $user->getAuthPassword());
        session()->put(self::FIRST_SIGN_IN, true);
        $this->data = [];

        $this->redirect(Filament::getUrl());
    }
}
