<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DeployReadinessEvidenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_distinguishes_reported_readiness_from_unavailable_evidence(): void
    {
        $this->actingAs($this->createSuperAdmin())->withSession(['locale' => 'en']);
        config(['deploy.remote.base_url' => 'https://executor.invalid', 'deploy.remote.shared_secret' => 'synthetic-test-only']);
        Http::preventStrayRequests();

        $ready = [
            'overall' => 'ready', 'allow_execute' => true,
            'summary_label' => 'Ready',
            'counts' => ['total' => 1, 'ok' => 1, 'warnings' => 0, 'blockers' => 0],
            'checks' => [['key' => 'synthetic', 'level' => 'ok', 'label' => 'Synthetic check']],
        ];
        $warning = array_replace($ready, [
            'overall' => 'warning',
            'counts' => ['total' => 1, 'ok' => 0, 'warnings' => 1, 'blockers' => 0],
            'checks' => [['key' => 'synthetic', 'level' => 'warning', 'label' => 'Synthetic check']],
        ]);
        $blocked = array_replace($ready, [
            'overall' => 'blocked', 'allow_execute' => false,
            'counts' => ['total' => 1, 'ok' => 0, 'warnings' => 0, 'blockers' => 1],
            'checks' => [['key' => 'synthetic', 'level' => 'blocker', 'label' => 'Synthetic check']],
        ]);
        $cases = [
            'ready' => [$ready, 'ready'],
            'warning' => [$warning, 'warning'],
            'blocked' => [$blocked, 'blocked'],
            'empty' => [[], 'unavailable'],
            'missing checks' => [array_replace($ready, ['checks' => []]), 'unavailable'],
            'unknown overall' => [array_replace($ready, ['overall' => 'unknown']), 'unavailable'],
            'contradictory detail' => [array_replace($ready, ['checks' => $blocked['checks']]), 'unavailable'],
            'negative counts' => [array_replace($ready, ['counts' => ['total' => 1, 'ok' => 2, 'warnings' => -1, 'blockers' => 0]]), 'unavailable'],
            'denied' => [array_replace($ready, ['allow_execute' => false]), 'unavailable'],
            'unknown detail' => [array_replace($ready, ['checks' => [['level' => 'unknown']]]), 'unavailable'],
            'non-integer count' => [array_replace($ready, ['counts' => ['total' => 1, 'ok' => '1', 'warnings' => 0, 'blockers' => 0]]), 'unavailable'],
        ];
        $url = 'https://executor.invalid/api/internal/deploy-center/status';
        $sequence = Http::sequence();
        foreach ($cases as [$report, $state]) {
            $sequence->push(['ok' => true, 'data' => [
                'enabled' => true, 'readiness' => $report,
                'logs' => [['name' => 'synthetic.log', 'size' => 10]],
                'backups' => [['name' => 'synthetic.zip', 'size' => 10]],
            ]]);
        }
        $sequence->push(['ok' => false], 503);
        Http::fake([$url => $sequence]);

        foreach ($cases as $name => [$report, $state]) {
            $page = $this->get(route('admin.settings.deploy-center'))->assertOk();
            $page->assertViewHas('readiness_evidence_available', $state !== 'unavailable');
            $page->assertSee('data-readiness-state="'.$state.'"', false);
            $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'), $name);
            $page->assertHeader('Referrer-Policy', 'no-referrer');
            $this->assertNull($page->viewData('logs')[0]['modified_at'], $name);
            $this->assertNull($page->viewData('backups')[0]['modified_at'], $name);
        }
        $this->get(route('admin.settings.deploy-center'))->assertOk()
            ->assertViewHas('readiness_evidence_available', false)
            ->assertSee('data-readiness-state="unavailable"', false);

        Http::assertSentCount(count($cases) + 1);
        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET' || $request->url() !== $url);
    }
}
