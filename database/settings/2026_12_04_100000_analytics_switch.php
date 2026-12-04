<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * Integrations (App\Settings\IntegrationSettings; owner, 2026-12-04): the confirmed Google Analytics measurement ID
 * G-YDERNR1R8D (Google's own setup page) is saved, and a switch keeps Analytics off until the client approves the
 * Privacy Policy text. An ID already saved stays as it is.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        if (! $this->migrator->exists('integrations.ga4_enabled')) {
            $this->migrator->add('integrations.ga4_enabled', false);
        }
        $this->migrator->update('integrations.ga4_measurement_id', fn (?string $id) => is_string($id) && trim($id) !== '' ? $id : 'G-YDERNR1R8D');
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('integrations.ga4_enabled');
    }
};
