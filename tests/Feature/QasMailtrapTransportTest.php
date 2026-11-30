<?php

namespace Tests\Feature;

use App\Services\System\OutboundDeliveryBlocked;
use App\Services\System\OutboundDeliveryPolicy;
use App\Services\System\QasMailtrapTransport;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use ReflectionProperty;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class QasMailtrapTransportTest extends TestCase
{
    private function sandbox(): void
    {
        $this->app->instance('env', 'staging');
        config([
            'app.env' => 'staging',
            'app.url' => 'https://v42.tag-marketplace.com',
            'app.debug' => false,
            'mail.default' => 'qas_mailtrap',
            'outbound.live_email' => false,
            'outbound.live_whatsapp' => false,
            'outbound.qas_mailtrap.enabled' => true,
            'outbound.qas_mailtrap.username' => 'synthetic-user',
            'outbound.qas_mailtrap.password' => 'synthetic-password',
            'outbound.qas_mailtrap.recipients' => 'qa-a@example.invalid,qa-b@example.invalid',
        ]);
    }

    public function test_default_mode_and_live_policy_are_unchanged(): void
    {
        $this->assertSame('array', config('mail.default'));
        $this->assertFalse(config('outbound.qas_mailtrap.enabled'));
        $this->blocked(fn () => Mail::mailer('qas_mailtrap'));
        $this->assertInstanceOf(ArrayTransport::class, Mail::mailer()->getSymfonyTransport());

        $this->sandbox();
        $policy = app(OutboundDeliveryPolicy::class);
        $this->assertFalse($policy->allows('email'));
        $this->assertFalse($policy->allowsDelivery('email'));
        $this->assertFalse($policy->allows('whatsapp'));
        foreach (['smtp', 'log', 'sendmail', 'failover', 'roundrobin'] as $name) {
            $this->blocked(fn () => Mail::mailer($name));
        }
    }

    public function test_real_factory_pins_host_port_and_requires_tls_without_connecting(): void
    {
        $this->sandbox();
        $manager = app('mail.manager');
        $manager->extend('qas_mailtrap', fn () => $this->fail('Custom transport must not run.'));
        $transport = Mail::mailer()->getSymfonyTransport();
        $this->assertInstanceOf(QasMailtrapTransport::class, $transport);
        $inner = (new ReflectionProperty($transport, 'inner'))->getValue($transport);
        $this->assertInstanceOf(EsmtpTransport::class, $inner);
        $this->assertSame('sandbox.smtp.mailtrap.io', $inner->getStream()->getHost());
        $this->assertSame(2525, $inner->getStream()->getPort());
        $this->assertTrue($inner->isAutoTls());
        $this->assertTrue($inner->isTlsRequired());

        foreach ([
            ['host' => 'smtp.example.test'],
            ['port' => 587],
            ['url' => 'smtp://smtp.example.test'],
            ['require_tls' => false],
            ['name' => 'other'],
        ] as $override) {
            $this->blocked(fn () => $manager->createSymfonyTransport(['transport' => 'qas_mailtrap', ...$override]));
        }
        config(['mail.mailers.qas_mailtrap.transport' => 'smtp']);
        $this->blocked(fn () => Mail::mailer('qas_mailtrap'));
    }

    public function test_only_single_enrolled_synthetic_recipient_reaches_capture_and_never_other_recipients(): void
    {
        $this->sandbox();
        $capture = new ArrayTransport;
        $transport = new QasMailtrapTransport($capture);

        foreach (['qa-a@example.invalid', 'qa-b@example.invalid'] as $address) {
            $this->assertNotNull($transport->send($this->message($address)));
        }
        $this->assertCount(2, $capture->messages());

        // Others retain the existing local array behaviour without SMTP.
        foreach ([
            $this->message('qa-other@example.invalid'),
            $this->message('real@example.com'),
            $this->message('qa-a@example.invalid')->addTo('qa-b@example.invalid'),
            $this->message('qa-a@example.invalid')->cc('real@example.com'),
            $this->message('qa-a@example.invalid')->bcc('real@example.com'),
        ] as $message) {
            $transport->send($message);
        }
        $transport->send($this->message('qa-a@example.invalid'), new Envelope(
            new Address('sender@example.invalid'), [new Address('real@example.com')]
        ));
        $transport->send($this->message('real@example.com'), new Envelope(
            new Address('sender@example.invalid'), [new Address('qa-a@example.invalid')]
        ));
        $this->assertCount(2, $capture->messages());
    }

    public function test_resolution_and_cached_send_fail_closed_when_configuration_changes(): void
    {
        foreach ([
            ['app.env' => 'production'],
            ['app.url' => 'https://other.example.invalid'],
            ['app.debug' => true],
            ['outbound.live_email' => true],
            ['outbound.live_whatsapp' => true],
            ['outbound.qas_mailtrap.enabled' => false],
            ['outbound.qas_mailtrap.enabled' => 'true'],
            ['outbound.qas_mailtrap.username' => null],
            ['outbound.qas_mailtrap.password' => ''],
            ['outbound.qas_mailtrap.recipients' => ''],
            ['outbound.qas_mailtrap.recipients' => 'real@example.com'],
            ['outbound.qas_mailtrap.recipients' => 'a@example.invalid,b@example.invalid,c@example.invalid'],
            ['mail.default' => 'array'],
        ] as $override) {
            $this->sandbox();
            $capture = new ArrayTransport;
            $cached = new QasMailtrapTransport($capture);
            config($override);
            $this->blocked(fn () => QasMailtrapTransport::create());
            $this->blocked(fn () => $cached->send($this->message('qa-a@example.invalid')));
            $this->assertCount(0, $capture->messages());
        }

        $this->sandbox();
        $capture = new ArrayTransport;
        $cached = new QasMailtrapTransport($capture);
        $this->app->instance('env', 'production');
        $this->blocked(fn () => QasMailtrapTransport::create());
        $this->blocked(fn () => $cached->send($this->message('qa-a@example.invalid')));
        $this->assertCount(0, $capture->messages());

        $this->sandbox();
        $capture = new ArrayTransport;
        $cached = new QasMailtrapTransport($capture);
        config(['outbound.qas_mailtrap.password' => 'changed-synthetic-password']);
        $this->blocked(fn () => $cached->send($this->message('qa-a@example.invalid')));
        $this->assertCount(0, $capture->messages());
    }

    private function message(string $to): Email
    {
        return (new Email)->from('sender@example.invalid')->to($to)->subject('Synthetic')->text('Synthetic');
    }

    private function blocked(callable $action): void
    {
        try {
            $action();
            $this->fail('Expected outbound denial.');
        } catch (OutboundDeliveryBlocked $e) {
            $this->assertSame(OutboundDeliveryPolicy::BLOCKED, $e->getMessage());
        }
    }
}
