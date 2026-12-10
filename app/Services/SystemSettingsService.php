<?php

namespace App\Services;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Schema;

/**
 * System settings editable on the settings page.
 *
 * Only a curated list of options is exposed (never secrets or infrastructure
 * drivers). Each option corresponds to a real `config()` key; chosen values
 * are stored in `system_settings` and applied at runtime by `applyOverrides()`
 * (overrides `config/*.php` files without modifying them).
 *
 * @phpstan-type SettingField array{
 *     label: string,
 *     type: string,
 *     default: int|float|bool|string,
 *     min?: int|float,
 *     max?: int|float,
 *     step?: int|float,
 *     unit?: string,
 *     help: string,
 *     options?: array<string, string>
 * }
 * @phpstan-type SettingGroup array{
 *     label: string,
 *     description: string,
 *     fields: array<string, SettingField>
 * }
 */
final class SystemSettingsService
{
    /**
     * Configuration groups shown on the page, in order.
     * `type`: text | number | float | select | bool
     *
     * @return array<string, SettingGroup>
     */
    public function groups(): array
    {
        return [
            'app' => [
                'label' => __('common.application'),
                'description' => __('common.general_application_identity_and_preferences'),
                'fields' => [
                    'app.name' => [
                        'label' => __('common.application_name'),
                        'type' => 'text',
                        'default' => 'Fault Management',
                        'help' => __('common.name_displayed_in_title_and_email_notifications'),
                    ],
                    'app.locale' => [
                        'label' => __('common.default_language'),
                        'type' => 'select',
                        'default' => 'en-US',
                        'options' => $this->localeOptions(),
                        'help' => __('common.language_used_when_the_user_did_not_choose_another'),
                    ],
                    'app.timezone' => [
                        'label' => __('common.time_zone'),
                        'type' => 'select',
                        'default' => 'UTC',
                        'options' => $this->timezones(),
                        'help' => __('messages.time_zone_used_in_system_dates_and_times'),
                    ],
                ],
            ],
            'auth' => [
                'label' => __('auth.authentication'),
                'description' => __('auth.login_security_limits_and_session_validity'),
                'fields' => [
                    'services.custom.auth.max_attempts' => [
                        'label' => __('auth.login_attempts'),
                        'type' => 'number',
                        'min' => 1,
                        'max' => 20,
                        'default' => 5,
                        'help' => __('common.maximum_number_of_attempts_before_blocking_1_20'),
                    ],
                    'services.custom.auth.lockout_minutes' => [
                        'label' => __('common.blocking_minutes'),
                        'type' => 'number',
                        'min' => 1,
                        'max' => 120,
                        'unit' => 'min',
                        'default' => 15,
                        'help' => __('common.blocking_time_after_exceeding_retries_1_120'),
                    ],
                    'services.custom.auth.token_expiry_days' => [
                        'label' => __('common.token_validity_days'),
                        'type' => 'number',
                        'min' => 1,
                        'max' => 365,
                        'default' => 30,
                        'help' => __('auth.authentication_tokens_validity_days_1_365'),
                    ],
                ],
            ],
            'budget' => [
                'label' => __('common.budgets'),
                'description' => __('stock_part.threshold_above_which_a_budget_needs_approval'),
                'fields' => [
                    'services.custom.budget.threshold' => [
                        'label' => __('common.approval_threshold_eur'),
                        'type' => 'float',
                        'min' => 0,
                        'max' => 100000,
                        'step' => 0.5,
                        'unit' => '€',
                        'default' => 50.0,
                        'help' => __('common.budgets_above_this_value_require_authorization_0_100000'),
                    ],
                ],
            ],
            'ai' => [
                'label' => __('common.artificial_intelligence'),
                'description' => __('tickets.model_used_in_automatic_ticket_recommendations'),
                'fields' => [
                    'services.custom.ai.model' => [
                        'label' => __('common.model'),
                        'type' => 'text',
                        'default' => 'gpt-4o-mini',
                        'help' => __('common.model_identifier_e_g_gpt_4o_mini_gpt_4o'),
                    ],
                    'services.custom.ai.temperature' => [
                        'label' => __('common.temperature'),
                        'type' => 'float',
                        'min' => 0,
                        'max' => 2,
                        'step' => 0.1,
                        'default' => 0.1,
                        'help' => __('common.creativity_of_responses_0_is_most_deterministic_0_2'),
                    ],
                ],
            ],
            'analytics' => [
                'label' => __('common.Analytics'),
                'description' => __('dashboard.parameters_used_in_analysis_panel_calculations'),
                'fields' => [
                    'services.custom.analytics.system_availability' => [
                        'label' => __('messages.system_availability'),
                        'type' => 'float',
                        'min' => 0,
                        'max' => 100,
                        'step' => 0.1,
                        'unit' => '%',
                        'default' => 99.9,
                        'help' => __('common.availability_target_presented_in_the_report_0_100'),
                    ],
                ],
            ],
            'pagination' => [
                'label' => __('common.pagination'),
                'description' => __('auth.number_of_records_per_page_in_each_context'),
                'fields' => [
                    'services.custom.pagination.default_per_page' => [
                        'label' => __('common.pattern_per_page'),
                        'type' => 'number',
                        'min' => 5,
                        'max' => 100,
                        'default' => 15,
                        'help' => __('tickets.general_listings_tickets_equipment_5_to_100'),
                    ],
                    'services.custom.pagination.admin_per_page' => [
                        'label' => __('common.administration_per_page'),
                        'type' => 'number',
                        'min' => 10,
                        'max' => 200,
                        'default' => 50,
                        'help' => __('common.administration_listings_audit_users_10_to_200'),
                    ],
                ],
            ],
            'tokens' => [
                'label' => __('common.api_tokens'),
                'description' => __('common.length_of_tokens_generated_for_api_access'),
                'fields' => [
                    'services.custom.tokens.length' => [
                        'label' => __('common.token_length'),
                        'type' => 'number',
                        'min' => 20,
                        'max' => 128,
                        'default' => 60,
                        'help' => __('common.api_token_characters_20_128'),
                    ],
                ],
            ],
            'notification' => [
                'label' => __('common.notifications'),
                'description' => __('messages.the_system_s_default_email_sending_channel'),
                'fields' => [
                    'services.custom.notification.mailer' => [
                        'label' => __('common.email_transport'),
                        'type' => 'select',
                        'default' => 'mailgun_fallback',
                        'options' => $this->mailers(),
                        'help' => __('common.transport_used_for_automatic_emails'),
                    ],
                ],
            ],
            'backup' => [
                'label' => __('ui.Backups'),
                'description' => __('common.preservation_and_compression_of_database_backup_copies'),
                'fields' => [
                    'backup.retention.days' => [
                        'label' => __('common.retention_days'),
                        'type' => 'number',
                        'min' => 1,
                        'max' => 365,
                        'unit' => 'dias',
                        'default' => 30,
                        'help' => __('ui.backups_older_than_this_number_of_days_are_deleted_1_365'),
                    ],
                    'backup.database.compression' => [
                        'label' => __('ui.compress_backups'),
                        'type' => 'bool',
                        'default' => true,
                        'help' => __('common.gzip_compression_of_backups'),
                    ],
                ],
            ],
        ];
    }

    /**
     * Effective value of a key: DB-stored override if exists,
     * otherwise the current config() value.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        /** @var array<string, mixed> $overrides */
        $overrides = SystemSetting::query()->pluck('value', 'key')->toArray();

        $values = [];

        foreach ($this->groups() as $group) {
            $values = array_merge($values, $this->resolveValues($group, $overrides));
        }

        return $values;
    }

    /**
     * Saves one or multiple fields (validation + cast) and returns the
     * normalized applied values.
     *
     * @param  array<string, mixed>  $updates
     * @return array<string, mixed>
     */
    public function update(array $updates): array
    {
        $saved = [];

        foreach ($updates as $key => $value) {
            $field = $this->findField($key);

            if ($field === null) {
                continue;
            }

            $normalized = $this->normalize($field, $value);

            SystemSetting::updateOrCreate(['key' => $key], ['value' => (string) $normalized]);
            config([$key => $normalized]);

            $saved[$key] = $normalized;
        }

        return $saved;
    }

    /**
     * Removes saved overrides from a group, restoring config file values.
     * Returns the effective values of the group.
     *
     * @return array<string, mixed>
     */
    public function reset(string $groupId): array
    {
        $group = $this->findGroup($groupId);

        if ($group === null) {
            return [];
        }

        foreach (array_keys($group['fields']) as $key) {
            SystemSetting::query()->where('key', $key)->delete();
        }

        /** @var array<string, mixed> $overrides */
        $overrides = SystemSetting::query()->pluck('value', 'key')->toArray();

        return $this->resolveValues($group, $overrides);
    }

    /**
     * @param  SettingGroup  $group
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function resolveValues(array $group, array $overrides): array
    {
        $values = [];

        foreach ($group['fields'] as $key => $field) {
            if (array_key_exists($key, $overrides)) {
                $values[$key] = $this->cast($field, $overrides[$key]);

                continue;
            }

            $current = config($key);

            $values[$key] = $current !== null ? $this->cast($field, $current) : $field['default'];
        }

        return $values;
    }

    /**
     * Applies saved overrides to the config() repository at runtime.
     * Called in AppServiceProvider boot.
     */
    public function applyOverrides(): void
    {
        try {
            if (! Schema::connection('platform')->hasTable('system_settings')) {
                return;
            }
        } catch (\Throwable $e) {
            return;
        }

        try {
            /** @var array<string, mixed> $rows */
            $rows = SystemSetting::query()->pluck('value', 'key')->toArray();

            foreach ($rows as $key => $value) {
                $field = $this->findField($key);

                if ($field === null) {
                    continue;
                }

                config([$key => $this->cast($field, $value)]);
            }

            $timezone = config('app.timezone');

            if (is_string($timezone) && $timezone !== '' && in_array($timezone, timezone_identifiers_list(), true)) {
                date_default_timezone_set($timezone);
            }
        } catch (\Throwable $e) {
            // database unavailable during boot (installation/maintenance)
        }
    }

    /**
     * @return SettingGroup|null
     */
    private function findGroup(string $groupId): ?array
    {
        return $this->groups()[$groupId] ?? null;
    }

    /**
     * @return SettingField|null
     */
    private function findField(string $key): ?array
    {
        foreach ($this->groups() as $group) {
            if (isset($group['fields'][$key])) {
                return $group['fields'][$key];
            }
        }

        return null;
    }

    /**
     * @param  SettingField  $field
     */
    private function cast(array $field, mixed $value): int|float|bool|string
    {
        return match ($field['type']) {
            'number' => is_numeric($value) ? (int) $value : 0,
            'float' => is_numeric($value) ? (float) $value : 0.0,
            'bool' => filter_var($value, FILTER_VALIDATE_BOOL),
            default => is_scalar($value) ? (string) $value : '',
        };
    }

    /**
     * @param  SettingField  $field
     */
    private function normalize(array $field, mixed $value): int|float|bool|string
    {
        return match ($field['type']) {
            'number' => (int) max($field['min'] ?? 0, min($field['max'] ?? PHP_INT_MAX, is_numeric($value) ? (int) round((float) $value) : 0)),
            'float' => (float) max($field['min'] ?? 0, min($field['max'] ?? PHP_INT_MAX, is_numeric($value) ? (float) $value : 0.0)),
            'bool' => filter_var($value, FILTER_VALIDATE_BOOL),
            'select' => $this->normalizeSelect($field, $value),
            default => is_scalar($value) ? trim((string) $value) : '',
        };
    }

    /**
     * @param  SettingField  $field
     */
    private function normalizeSelect(array $field, mixed $value): string
    {
        $candidate = is_scalar($value) ? (string) $value : '';
        $options = $field['options'] ?? [];

        if (array_key_exists($candidate, $options)) {
            return $candidate;
        }

        if (in_array($candidate, array_values($options), true)) {
            return $candidate;
        }

        return (string) $field['default'];
    }

    /**
     * Locales supported by the system, derived from config('locales').
     *
     * @return array<string, string>
     */
    private function localeOptions(): array
    {
        $options = [];

        foreach (LocaleService::all() as $code => $meta) {
            $options[$code] = $meta['name'];
        }

        return $options;
    }

    /**
     * Available email options, derived from the configured mailers.
     *
     * @return array<string, string>
     */
    private function mailers(): array
    {
        $mailers = config('mail.mailers');
        $keys = is_array($mailers) ? array_keys($mailers) : [];

        $labels = [
            'log' => __('auth.record_log'),
            'smtp' => 'SMTP',
            'sendmail' => 'Sendmail',
            'mailgun' => 'Mailgun',
            'sendgrid' => 'SendGrid',
            'ses' => 'Amazon SES',
            'postmark' => 'Postmark',
            'resend' => 'Resend',
            'mailgun_fallback' => __('ui.mailgun_sendgrid_fallback'),
            'failover' => __('common.Failover'),
            'roundrobin' => __('common.round_robin'),
            'array' => __('common.array_test'),
        ];

        $options = [];

        foreach ($keys as $key) {
            if (! is_string($key)) {
                continue;
            }

            $options[$key] = $labels[$key] ?? $key;
        }

        return $options;
    }

    /**
     * Most common timezones, with UTC first.
     *
     * @return array<string, string>
     */
    private function timezones(): array
    {
        $common = [
            'UTC',
            'Europe/Lisbon',
            'Atlantic/Azores',
            'Europe/London',
            'Europe/Paris',
            'Europe/Madrid',
            'Europe/Berlin',
            'Europe/Rome',
            'America/Sao_Paulo',
            'America/New_York',
            'America/Chicago',
            'America/Los_Angeles',
            'Africa/Luanda',
            'Africa/Maputo',
            'Africa/Cape_Town',
            'Africa/Lagos',
            'Asia/Tokyo',
            'Asia/Shanghai',
            'Asia/Dubai',
            'Australia/Sydney',
        ];

        $options = [];

        foreach ($common as $zone) {
            $options[$zone] = str_replace('_', ' ', $zone);
        }

        return $options;
    }
}
