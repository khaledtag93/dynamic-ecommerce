<?php

namespace Tests\Feature;

use App\Services\Operations\HeartbeatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OperationsHealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_scheduler_heartbeat_records_scheduler_and_queue_activity(): void
    {
        config(['queue.default' => 'sync']);

        $exit = Artisan::call('ops:heartbeat');

        $this->assertSame(0, $exit);
        $this->assertDatabaseHas('operations_heartbeats', ['name' => 'scheduler']);
        $this->assertDatabaseHas('operations_heartbeats', ['name' => 'queue']);
    }

    public function test_non_strict_health_passes_with_fresh_heartbeats(): void
    {
        config(['queue.default' => 'sync']);

        Artisan::call('ops:heartbeat');

        $this->assertSame(0, Artisan::call('ops:health', ['--max-age' => 180]));
    }

    public function test_strict_health_rejects_sync_queue(): void
    {
        config(['queue.default' => 'sync']);

        Artisan::call('ops:heartbeat');

        $this->assertSame(1, Artisan::call('ops:health', ['--strict' => true]));
        $this->assertStringContainsString(
            'Strict mode requires an asynchronous queue driver.',
            Artisan::output(),
        );
    }

    public function test_health_fails_when_scheduler_heartbeat_is_stale(): void
    {
        $heartbeats = app(HeartbeatService::class);
        $heartbeats->beat('scheduler');
        $heartbeats->beat('queue');

        DB::table('operations_heartbeats')
            ->where('name', 'scheduler')
            ->update(['last_seen_at' => now()->subMinutes(10)]);

        $this->assertSame(1, Artisan::call('ops:health', ['--max-age' => 60]));
    }

    public function test_health_rejects_queue_heartbeat_from_another_connection(): void
    {
        config(['queue.default' => 'database']);

        $heartbeats = app(HeartbeatService::class);
        $heartbeats->beat('scheduler');
        $heartbeats->beat('queue', ['connection' => 'sync']);

        $this->assertSame(1, Artisan::call('ops:health', ['--max-age' => 180]));
        $this->assertStringContainsString('connection mismatch: sync', Artisan::output());
    }

    public function test_health_rejects_future_heartbeat_even_if_near_freshness_window(): void
    {
        config(['queue.default'=>'database']);
        $heartbeats=app(HeartbeatService::class);
        $heartbeats->beat('scheduler');
        $heartbeats->beat('queue',['connection'=>'database']);
        DB::table('operations_heartbeats')->where('name','scheduler')->update(['last_seen_at'=>now()->addSeconds(45)]);
        $this->assertSame(1, Artisan::call('ops:health',['--strict'=>true]));
        $this->assertStringContainsString('heartbeat timestamp is in the future',Artisan::output());
    }

    public function test_notification_monitoring_uses_strict_runtime_evidence_and_does_not_greenlight_empty_delivery_history(): void
    {
        config(['queue.default'=>'database']);
        $monitor = app(\App\Services\Commerce\QueueMonitoringService::class);
        $missing = $monitor->dashboard();
        $this->assertFalse($missing['runtime']['healthy']);
        $this->assertSame('critical', $missing['workerResilience']['status']);
        $this->assertFalse($missing['releaseChecklist'][0]['done']);
        $this->assertNotSame('success',$missing['health']['tone']);
        $this->assertFalse($missing['releaseChecklist'][3]['done']);
        $this->assertFalse($missing['releaseChecklist'][4]['done']);
        $this->assertFalse($missing['releaseChecklist'][5]['done']);
        $hb=app(HeartbeatService::class);
        $hb->beat('scheduler'); $hb->beat('queue',['connection'=>'database']);
        $fresh=$monitor->dashboard();
        $this->assertTrue($fresh['runtime']['healthy']);
        $this->assertTrue($fresh['releaseChecklist'][0]['done']);
        $this->assertFalse($fresh['releaseChecklist'][3]['done']);
        $this->assertSame(0, Artisan::call('ops:health',['--strict'=>true,'--json'=>true]));
        $this->assertTrue(json_decode(Artisan::output(),true)['healthy']);
        $admin=$this->createSuperAdmin();
        $this->actingAs($admin)->get(route('admin.settings.notifications.diagnostics'))->assertOk()
            ->assertSee('Runtime check passed')->assertSee('No delivery evidence')->assertDontSee('Runtime not verified');
        DB::table('operations_heartbeats')->where('name','queue')->update(['last_seen_at'=>now()->subMinutes(10)]);
        $stale=$monitor->dashboard();
        $this->assertFalse($stale['runtime']['healthy']);
        $this->assertFalse($stale['releaseChecklist'][0]['done']);
        $this->assertSame(1, Artisan::call('ops:health',['--strict'=>true,'--json'=>true]));
        $this->assertFalse(json_decode(Artisan::output(),true)['healthy']);
        $this->actingAs($admin)->get(route('admin.settings.notifications.diagnostics'))->assertOk()
            ->assertSee('Runtime not verified')->assertSee('No delivery evidence');
    }

    public function test_actual_database_worker_reports_consumed_connection_not_configured_default(): void
    {
        config(['queue.default'=>'database']);
        $this->assertGreaterThan(120, (int) config('queue.connections.database.retry_after'));
        Artisan::call('ops:heartbeat');
        $this->assertDatabaseCount('jobs',1);
        $this->assertSame(1,Artisan::call('ops:health',['--strict'=>true]));
        config(['queue.connections.alternate'=>config('queue.connections.database'),'queue.default'=>'alternate']);
        $this->assertSame(0,Artisan::call('queue:work',[
            'connection'=>'database','--queue'=>'default','--once'=>true,'--timeout'=>60,'--tries'=>1,
        ]));
        $this->assertDatabaseCount('jobs',0);
        $this->assertDatabaseCount('failed_jobs',0);
        $this->assertSame('database',json_decode(app(HeartbeatService::class)->get('queue')->context,true)['connection']);
        $this->assertSame(1,Artisan::call('ops:health',['--strict'=>true]));
        $this->assertStringContainsString('connection mismatch: database',Artisan::output());
        config(['queue.default'=>'database']);
        $this->assertSame(0,Artisan::call('ops:health',['--strict'=>true]));
    }

    public function test_strict_database_queue_health_reports_pending_and_failed_jobs(): void
    {
        config(['queue.default' => 'database']);

        $heartbeats = app(HeartbeatService::class);
        $heartbeats->beat('scheduler');
        $heartbeats->beat('queue', ['connection' => 'database']);

        $this->assertSame(0, Artisan::call('ops:health', ['--strict' => true]));
        $this->assertStringContainsString('database', Artisan::output());
    }
}
