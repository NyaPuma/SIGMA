<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Models\Equipment;
use App\Models\Ticket;
use Tests\Base\FeatureTestCase;

/**
 * The telemetry simulation fabricates anomalies: it must be an explicit
 * development utility, never an automatic production process.
 */
final class TelemetrySimulationGuardTest extends FeatureTestCase
{
    private string $originalEnvironment = 'testing';

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalEnvironment = (string) $this->app['env'];
        $this->createAdmin();
        Equipment::factory()->create(['active' => true]);
        config(['telemetry.simulation.enabled' => false]);
    }

    protected function tearDown(): void
    {
        $this->app['env'] = $this->originalEnvironment;

        parent::tearDown();
    }

    public function test_the_simulation_is_rejected_when_disabled(): void
    {
        $before = Ticket::count();

        $this->artisan('telemetry:simulate', ['--equipments' => 1, '--probability' => 100])
            ->expectsOutputToContain('Telemetry simulation refused')
            ->assertExitCode(1);

        $this->assertSame($before, Ticket::count());
    }

    public function test_the_simulation_is_rejected_in_production_even_when_enabled(): void
    {
        config(['telemetry.simulation.enabled' => true]);
        $this->app['env'] = 'production';

        $before = Ticket::count();

        $this->artisan('telemetry:simulate', ['--equipments' => 1, '--probability' => 100])
            ->expectsOutputToContain('Telemetry simulation refused')
            ->assertExitCode(1);

        $this->assertSame($before, Ticket::count());
    }

    public function test_the_simulation_is_rejected_in_staging_even_when_enabled(): void
    {
        config(['telemetry.simulation.enabled' => true]);
        $this->app['env'] = 'staging';

        $before = Ticket::count();

        $this->artisan('telemetry:simulate', ['--equipments' => 1, '--probability' => 100])
            ->expectsOutputToContain('Telemetry simulation refused')
            ->assertExitCode(1);

        $this->assertSame($before, Ticket::count());
    }

    public function test_local_execution_works_only_when_explicitly_enabled(): void
    {
        $this->app['env'] = 'local';
        config(['telemetry.simulation.enabled' => true]);

        $before = Ticket::count();

        $this->artisan('telemetry:simulate', ['--equipments' => 1, '--probability' => 100])
            ->assertExitCode(0);

        $this->assertGreaterThan($before, Ticket::count());
    }

    public function test_dry_run_is_also_refused_when_disabled(): void
    {
        $before = Ticket::count();

        $this->artisan('telemetry:simulate', ['--equipments' => 1, '--probability' => 100, '--dry-run' => true])
            ->assertExitCode(1);

        $this->assertSame($before, Ticket::count());
    }

    public function test_dry_run_never_persists_tickets(): void
    {
        config(['telemetry.simulation.enabled' => true]);

        $before = Ticket::count();

        $this->artisan('telemetry:simulate', ['--equipments' => 1, '--probability' => 100, '--dry-run' => true])
            ->assertExitCode(0);

        $this->assertSame($before, Ticket::count());
    }
}
