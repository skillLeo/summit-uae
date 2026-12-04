<?php

namespace App\Filament\Pages\Auth\Concerns;

use Filament\Auth\MultiFactor\Contracts\MultiFactorAuthenticationProvider;
use Filament\Facades\Filament;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;

/**
 * The two-factor methods for the set-up page and the profile, as Filament lists them, leaving out a method with nothing
 * to show: the e-mail code while e-mail does not go out (App\Filament\Support\EmailCodeAuthentication), which would
 * otherwise leave an empty row.
 */
trait ListsTwoFactorMethods
{
    /** @return array<Component> */
    protected function twoFactorMethodGroups(): array
    {
        $user = Filament::auth()->user();

        return collect(Filament::getMultiFactorAuthenticationProviders())
            ->sort(fn (MultiFactorAuthenticationProvider $provider): int => $provider->isEnabled($user) ? 0 : 1)
            ->map(fn (MultiFactorAuthenticationProvider $provider): array => [$provider, $provider->getManagementSchemaComponents()])
            ->filter(fn (array $entry): bool => $entry[1] !== [])
            ->map(fn (array $entry): Component => Group::make($entry[1])->statePath($entry[0]->getId()))
            ->values()
            ->all();
    }
}
