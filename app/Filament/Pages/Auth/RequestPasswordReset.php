<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\PasswordReset\RequestPasswordReset as BaseRequestPasswordReset;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Password;

/**
 * "Forgot password?" (shown only once e-mail really goes out; AdminPanelProvider::passwordResetActions()). The answer is
 * the same whether or not an account has the address, and whether or not a link was asked for a moment ago: nobody can
 * test which addresses have an admin account. Filament still limits each visitor to 2 requests a minute.
 */
class RequestPasswordReset extends BaseRequestPasswordReset
{
    protected function getFailureNotification(string $status): ?Notification
    {
        if ($status === Password::INVALID_USER || $status === Password::RESET_THROTTLED) {
            $this->form->fill();

            return $this->getSentNotification(Password::RESET_LINK_SENT);
        }

        return parent::getFailureNotification($status);
    }
}
