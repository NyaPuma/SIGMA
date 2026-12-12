<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use Illuminate\Console\Scheduling\Schedule;
use Tests\Base\FeatureTestCase;

/**
 * The production scheduler must never run the synthetic telemetry, and the
 * legitimate recurring operations must stay scheduled.
 */
final class SchedulerConfigurationTest extends FeatureTestCase
{
    /**
     * @return array<int, array{command: string, expression: string}>
     */
    private function events(): array
    {
        // Boots the console kernel, which loads routes/console.php.
        $this->artisan('schedule:list')->assertExitCode(0);

        return collect(app(Schedule::class)->events())
            ->map(fn ($event): array => [
                'command' => (string) $event->command,
                'expression' => (string) $event->expression,
            ])
            ->all();
    }

    public function test_synthetic_telemetry_is_not_scheduled(): void
    {
        foreach ($this->events() as $event) {
            $this->assertStringNotContainsString('telemetry:simulate', $event['command']);
        }
    }

    public function test_recurring_preventive_maintenance_stays_scheduled_daily_at_three(): void
    {
        $maintenance = collect($this->events())
            ->first(fn (array $event): bool => str_contains($event['command'], 'maintenance:generate-due'));

        $this->assertNotNull($maintenance, 'maintenance:generate-due is no longer scheduled');
        $this->assertSame('0 3 * * *', $maintenance['expression']);
    }

    public function test_the_legitimate_scheduled_commands_remain_present(): void
    {
        $commands = implode("\n", array_column($this->events(), 'command'));

        foreach (['backup:run --clean', 'audit:partition --months=12', 'exports:prune', 'currency:update-rates'] as $expected) {
            $this->assertStringContainsString($expected, $commands, "{$expected} is no longer scheduled");
        }
    }
}
