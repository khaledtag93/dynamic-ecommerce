<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\AccountIdentityLifecycle;
use App\Services\Growth\GrowthValidationDemoService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use RuntimeException;
use Tests\TestCase;

class AccountIdentityLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_clears_orphan_token_but_preserves_other_owners(): void
    {
        Http::preventStrayRequests();
        $this->assertInstanceOf(ArrayTransport::class, Mail::mailer()->getSymfonyTransport());
        $old = User::factory()->create(['email' => 'orphan@example.test']);
        $other = User::factory()->create();
        $token = Password::broker()->createToken($old);
        $otherToken = Password::broker()->createToken($other);
        // Simulate an already-existing legacy orphan, not a supported writer.
        $old->delete();

        $this->post(route('register'), [
            'name' => 'New account', 'email' => 'orphan@example.test',
            'password' => 'new-account-password', 'password_confirmation' => 'new-account-password',
        ])->assertRedirect(route('frontend.home'))->assertSessionHasNoErrors();
        $new = User::query()->where('email', 'orphan@example.test')->sole();
        $this->assertNotSame($old->id, $new->id);
        $this->assertFalse(Password::broker()->tokenExists($new, $token));
        $this->assertTrue(Password::broker()->tokenExists($other, $otherToken));
        $newToken = Password::broker()->createToken($new);
        $this->assertTrue(Password::broker()->tokenExists($new, $newToken));
    }

    public function test_creation_collision_and_rollback_preserve_existing_tokens(): void
    {
        $owner = User::factory()->create();
        $token = Password::broker()->createToken($owner);
        try {
            AccountIdentityLifecycle::create(['name' => 'Collision', 'email' => $owner->email, 'password' => 'password']);
            $this->fail('Duplicate email must be rejected.');
        } catch (UniqueConstraintViolationException) {
            $this->assertTrue(Password::broker()->tokenExists($owner, $token));
        }
        $email = 'rollback-orphan@example.test';
        $old = User::factory()->create(['email' => $email]);
        $oldToken = Password::broker()->createToken($old);
        $old->delete();
        try {
            DB::transaction(function () use ($email): void {
                AccountIdentityLifecycle::create(['name' => 'Rollback', 'email' => $email, 'password' => 'password']);
                throw new RuntimeException('Synthetic rollback');
            });
            $this->fail('Expected rollback.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Synthetic rollback', $exception->getMessage());
        }
        $this->assertFalse(User::query()->where('email', $email)->exists());
        $this->assertTrue(Password::broker()->tokenExists($old, $oldToken));
    }

    public function test_growth_seed_clear_and_reseed_cancel_recovery_without_touching_other_owners(): void
    {
        $email = 'growth-demo-cart+growth_validation_demo@example.com';
        $demo = User::factory()->create(['email' => $email]);
        $other = User::factory()->create();
        $otherToken = Password::broker()->createToken($other);
        $token = Password::broker()->createToken($demo);
        $demo->forceFill(['pending_email' => 'next@example.test',
            'pending_email_expires_at' => now()->addHour(), 'pending_email_nonce' => str_repeat('a', 64)])->save();
        $service = app(GrowthValidationDemoService::class);
        $service->seed();
        $this->assertSame($demo->id, User::query()->where('email', $email)->sole()->id);
        $this->assertNull($demo->fresh()->pending_email);
        $this->assertNull($demo->fresh()->pending_email_expires_at);
        $this->assertNull($demo->fresh()->pending_email_nonce);
        $this->assertSame(1, $demo->fresh()->email_identity_version);
        $this->assertFalse(Password::broker()->tokenExists($demo, $token));
        $token = Password::broker()->createToken($demo);
        $service->clear();
        $this->assertNull($demo->fresh());
        $this->assertFalse(Password::broker()->tokenExists($demo, $token));
        $service->seed();
        $replacement = User::query()->where('email', $email)->sole();
        $this->assertNotSame($demo->id, $replacement->id);
        $this->assertFalse(Password::broker()->tokenExists($replacement, $token));
        $this->assertTrue(Password::broker()->tokenExists($other, $otherToken));
    }
}
