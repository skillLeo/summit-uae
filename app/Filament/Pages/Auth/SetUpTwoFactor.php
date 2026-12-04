<?php

namespace App\Filament\Pages\Auth;

use App\Filament\Http\Middleware\EnsureTwoFactor;
use App\Filament\Pages\Auth\Concerns\ListsTwoFactorMethods;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\Pages\SetUpRequiredMultiFactorAuthentication;
use Filament\Facades\Filament;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;

/**
 * Filament's "set up two-factor" page with a "Set up later" button (owner's decision, 2026-11-12): it lets a super
 * admin or admin into the panel for this sign-in only; EnsureTwoFactor asks again after the next sign-in, because the
 * session (and its flag) is renewed when signing in. Not offered right after a temporary password was replaced
 * (ChangePassword::FIRST_SIGN_IN): a new account sets up two-factor in its first sign-in.
 */
class SetUpTwoFactor extends SetUpRequiredMultiFactorAuthentication
{
    use ListsTwoFactorMethods;

    public function getMultiFactorAuthenticationContentComponent(): Component
    {
        return Section::make()->compact()->divided()->secondary()->schema($this->twoFactorMethodGroups());
    }

    public function getFooterActions(): array
    {
        return [
            $this->getContinueAction(),
            $this->laterAction(),
        ];
    }

    public function laterAction(): Action
    {
        return Action::make('later')
            ->label(__('admin_shell.two_factor_setup.later'))
            ->tooltip(__('admin_shell.two_factor_setup.later_hint'))
            ->color('gray')
            ->outlined()
            ->action(function () {
                session()->put(EnsureTwoFactor::SKIPPED, true);

                return redirect()->intended(Filament::getUrl());
            })
            // Not on the first sign-in with a temporary password (the owner, 2026-12-04: the client sets up two-factor then).
            ->visible(fn (): bool => ! $this->isEnabled() && session()->get(ChangePassword::FIRST_SIGN_IN) !== true);
    }
}
