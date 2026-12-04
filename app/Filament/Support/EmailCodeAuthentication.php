<?php

namespace App\Filament\Support;

use App\Support\MailHealth;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\Facades\Filament;

/**
 * Sign-in codes by e-mail (brief §12.2), offered for a new set-up only once e-mail really goes out
 * (MailHealth::sends()): with the log mailer the code would never arrive and whoever chose it could not sign in.
 * The method itself stays registered, so a person who already uses it is always asked for the code (fails closed:
 * while e-mail is down they cannot sign in until summit:reset-password clears it), and can still turn it off.
 */
class EmailCodeAuthentication extends EmailAuthentication
{
    public function getManagementSchemaComponents(): array
    {
        $user = Filament::auth()->user();
        if (! MailHealth::sends() && ($user === null || ! $this->isEnabled($user))) {
            return [];
        }

        return parent::getManagementSchemaComponents();
    }
}
