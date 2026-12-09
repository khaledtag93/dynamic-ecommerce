<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Database\Seeders\MerchantFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class MerchantOwnerOperationalQualificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_merchant_owner_uses_existing_identity_and_role_once(): void
    {
        $this->seed(MerchantFoundationSeeder::class);
        Notification::fake();
        $run = fn () => $this->artisan('merchant:provision-first-owner')
            ->expectsConfirmation('Confirm exclusive offline clean database; no web server or workers running.', 'yes')
            ->expectsQuestion('Owner name','Synthetic owner')
            ->expectsQuestion('Owner email','owner@example.invalid')
            ->expectsQuestion('Owner password (at least 16 characters)','Synthetic-Password-123')
            ->expectsQuestion('Repeat owner password','Synthetic-Password-123');
        $run()->assertSuccessful();
        $owner = User::query()->sole();
        $this->assertTrue($owner->isSuperAdmin());
        $this->assertTrue(Hash::check('Synthetic-Password-123',$owner->password));
        $this->assertNull($owner->email_verified_at);
        $this->assertDatabaseHas('admin_activity_logs',['action'=>'first_merchant_owner_provisioned','subject_id'=>$owner->id]);
        $run()->assertFailed();
        $this->assertDatabaseCount('users',1);
        $this->assertDatabaseCount('admin_activity_logs',1);
        $this->post(route('login'),['email'=>$owner->email,'password'=>'Synthetic-Password-123'])->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.settings.control'))->assertOk();
        Notification::assertNothingSent();
    }

    public function test_order_payment_follow_up_excludes_cancelled_without_changing_order_records(): void
    {
        $admin=$this->createSuperAdmin();
        $customer=User::factory()->create(['role_as'=>0]);
        $base=['user_id'=>$customer->id,'payment_method'=>Order::PAYMENT_METHOD_COD,'currency'=>'EGP',
            'grand_total'=>100,'customer_name'=>$customer->name,'customer_email'=>$customer->email,
            'customer_phone'=>'01000000000','shipping_address_line_1'=>'Synthetic','shipping_city'=>'Cairo'];
        foreach ([
            ['QA-FOLLOW-UP',Order::STATUS_PENDING,Order::PAYMENT_STATUS_UNPAID,Order::DELIVERY_STATUS_PENDING],
            ['QA-CANCELLED',Order::STATUS_CANCELLED,Order::PAYMENT_STATUS_FAILED,Order::DELIVERY_STATUS_CANCELLED],
            ['QA-PAID',Order::STATUS_COMPLETED,Order::PAYMENT_STATUS_PAID,Order::DELIVERY_STATUS_DELIVERED],
        ] as [$number,$status,$payment,$delivery]) {
            Order::create($base+['order_number'=>$number,'status'=>$status,'payment_status'=>$payment,'delivery_status'=>$delivery]);
        }
        $url=route('admin.orders.index',['queue'=>'unpaid']);
        $this->actingAs($admin)->withSession(['locale'=>'en'])->get($url)->assertOk()
            ->assertSee('QA-FOLLOW-UP')->assertDontSee('QA-CANCELLED')->assertDontSee('QA-PAID')
            ->assertViewHas('queueStats',fn ($stats)=>$stats['unpaid']===1);
        $this->withHeaders(['X-Live-List'=>'1'])->get($url)->assertOk()
            ->assertSee('QA-FOLLOW-UP')->assertDontSee('QA-CANCELLED')
            ->assertViewHas('queueStats',fn ($stats)=>$stats['unpaid']===1);
        $this->assertDatabaseHas('orders',['order_number'=>'QA-CANCELLED','payment_status'=>Order::PAYMENT_STATUS_FAILED]);
        $this->assertDatabaseCount('orders',3);
        $this->assertDatabaseCount('payments',0);
    }
}
