<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The production host disables proc_open: no scheduled task may need a process of its own (routes/console.php). */
final class SchedulerTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_scheduled_task_runs_inside_the_scheduler(): void
    {
        $this->artisan('schedule:list')->assertSuccessful(); // loads routes/console.php
        $events = collect(app(Schedule::class)->events());
        foreach ($events as $event) {
            $this->assertInstanceOf(CallbackEvent::class, $event, (string) $event->description);
        }
        foreach (['cms-publish-scheduled', 'backup-run', 'backup-clean', 'health-schedule-heartbeat', 'health-queue-heartbeat', 'health-check'] as $name) {
            $this->assertContains($name, $events->map(fn ($e) => (string) $e->description)->all());
        }
    }

    public function test_the_heartbeat_is_written(): void
    {
        $this->artisan('schedule:list');
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => $e->description === 'health-schedule-heartbeat');
        cache()->forget('health:checks:schedule:latestHeartbeatAt');
        $event->run(app());
        $this->assertNotNull(cache()->get('health:checks:schedule:latestHeartbeatAt'));
    }
}
