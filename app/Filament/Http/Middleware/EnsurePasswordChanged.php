<?php

namespace App\Filament\Http\Middleware;

use App\Filament\Pages\Auth\ChangePassword;
use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

/**
 * An account with a temporary password (users.password_change_required, set by summit:create-admin and
 * summit:reset-password --generate) is sent to the "Choose a new password" page before any other admin page, the
 * two-factor set-up included (this runs in the panel's auth middleware, before the pages' own middleware). Signing out
 * stays possible.
 */
final class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): mixed
    {
        $user = Filament::auth()->user();
        if (! $user instanceof User || $user->password_change_required !== true || $request->routeIs(ChangePassword::ROUTE, 'filament.admin.auth.logout')) {
            return $next($request);
        }

        return redirect()->guest(route(ChangePassword::ROUTE));
    }
}
