<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WhatsAppWorkspaceClosureTest extends TestCase
{
    use RefreshDatabase;

    public function test_whatsapp_log_filters_reject_free_text_and_malformed_identifiers(): void
    {
        $this->actingAs($this->createSuperAdmin());
        foreach (['search' => 'private@example.test', 'log_id' => '%_',
            'order_id' => str_repeat('9', 40), 'status' => ['failed']] as $key => $value) {
            $response = $this->get(route('admin.settings.whatsapp', [$key => $value]));
            $response->assertStatus(400)->assertSee(__('Invalid notification filters.'));
            $this->assertStringNotContainsString('private@example.test', $response->getContent());
        }
    }

    public function test_whatsapp_rate_limit_settings_are_validated_and_persisted(): void
    {
        $admin = $this->createSuperAdmin();

        $payload = $this->validPayload([
            'whatsapp_queue_backoff_seconds' => 45,
            'whatsapp_rate_limit_window_minutes' => 20,
            'whatsapp_rate_limit_max_attempts' => 7,
        ]);

        $this->actingAs($admin)
            ->put(route('admin.settings.whatsapp.update'), $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('website_settings', [
            'key' => 'whatsapp_queue_backoff_seconds',
            'value' => '45',
        ]);
        $this->assertDatabaseHas('website_settings', [
            'key' => 'whatsapp_rate_limit_window_minutes',
            'value' => '20',
        ]);
        $this->assertDatabaseHas('website_settings', [
            'key' => 'whatsapp_rate_limit_max_attempts',
            'value' => '7',
        ]);

        $this->put(route('admin.settings.whatsapp.update'), $this->validPayload([
            'whatsapp_queue_backoff_seconds' => '60,180,300',
        ]))->assertSessionHasErrors('whatsapp_queue_backoff_seconds');
    }

    public function test_whatsapp_primary_settings_and_log_filters_have_explicit_labels(): void
    {
        $view = file_get_contents(resource_path('views/admin/settings/whatsapp.blade.php'));

        foreach ([
            'whatsappDefaultProvider',
            'whatsappFallbackLocale',
            'whatsappQueueConnection',
            'whatsappQueueName',
            'whatsappQueueTries',
            'whatsappQueueBackoff',
            'whatsappQueueTimeout',
            'whatsappDuplicateWindow',
            'whatsappRateLimitWindow',
            'whatsappRateLimitAttempts',
            'whatsappLogId',
            'whatsappOrderId',
            'whatsappLogStatus',
            'whatsappLogMessageType',
        ] as $controlId) {
            $this->assertStringContainsString('for="' . $controlId . '"', $view);
            $this->assertStringContainsString('id="' . $controlId . '"', $view);
        }

        $this->assertStringContainsString(
            'id="whatsappQueueBackoff" type="number" min="0" max="3600"',
            $view
        );
        $this->assertStringNotContainsString("'60,180,300'", $view);
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'whatsapp_default_provider' => 'meta',
            'whatsapp_fallback_locale' => 'ar',
            'whatsapp_meta_graph_version' => 'v23.0',
            'whatsapp_template_order_confirmation_language_ar' => 'ar',
            'whatsapp_template_order_confirmation_language_en' => 'en_US',
            'whatsapp_template_order_status_update_language_ar' => 'ar',
            'whatsapp_template_order_status_update_language_en' => 'en_US',
            'whatsapp_template_delivery_update_language_ar' => 'ar',
            'whatsapp_template_delivery_update_language_en' => 'en_US',
        ], $overrides);
    }
}
