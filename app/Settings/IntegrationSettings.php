<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Integrations (docs/briefs/design2-only-black-header-ga4.md Part C), edited on Settings, Integrations
 * (App\Filament\Cms\Pages\Settings\Integrations; super admin only) and read by App\Support\Analytics:
 *
 *   ga4_measurement_id   the Google Analytics 4 measurement ID ("G-" and 6 to 12 capitals or digits), or null = the
 *                        server setting GA4_MEASUREMENT_ID (config services.ga4.id). Empty or invalid: no tag.
 *                        Default null; G-YDERNR1R8D since 2026-12-04 (the owner confirmed it).
 *   ga4_enabled          the switch: off, the public pages load no analytics at all, whatever the ID (owner,
 *                        2026-12-04: off until the client approves the Privacy Policy text). Default false.
 */
class IntegrationSettings extends Settings
{
    public ?string $ga4_measurement_id;

    public bool $ga4_enabled = false;

    public static function group(): string
    {
        return 'integrations';
    }
}
