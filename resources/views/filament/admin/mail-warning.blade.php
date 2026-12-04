{{--
    E-mail warning (the owner, 2026-12-04; App\Support\MailHealth): while the last e-mail the website tried to send
    failed, the super admin and the admin see this small notice on every panel page, with a plain reason. It goes away
    by itself once an e-mail is sent again (or `php artisan summit:mail-test` succeeds).
--}}
@php
    $user = auth()->user();
    $failure = $user instanceof \App\Models\User && $user->hasAnyRole(\App\Access\Screens::TWO_FACTOR_ROLES) ? \App\Support\MailHealth::lastFailure() : null;
@endphp
@if ($failure !== null)
    <div class="slc-demo-banner" role="status" data-mail-warning>
        <x-filament::icon icon="heroicon-o-exclamation-triangle" class="slc-demo-banner__icon" />
        <p>{{ __('admin_shell.mail.warning', ['date' => \Illuminate\Support\Carbon::parse($failure['at'])->timezone('Asia/Dubai')->translatedFormat('j M Y, H:i')]) }}
            {{ __('admin_shell.mail.reasons.'.$failure['reason']) }}</p>
    </div>
@endif
