<?php
// Diagnóstico: estas pruebas afirman defectos actuales; pasar no significa corrección.

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Hash,Http,Notification,Schema};
use App\Models\{User,Wallet,Promotion,Station};
use Laravel\Sanctum\Sanctum;

final class ProjectReviewTest extends TestCase {
    use RefreshDatabase;
    protected function setUp(): void {
        parent::setUp();
        Http::preventStrayRequests();
        Notification::fake();
        config(['database.connections.steve'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true]]);
    }
    public function test_client_can_credit_wallet_without_payment(): void {
        $user=User::factory()->create(['billing_document'=>'12345678']);
        $wallet=Wallet::create(['user_id'=>$user->id,'balance'=>0,'currency'=>'BOB']);
        Sanctum::actingAs($user);
        $this->postJson('/api/v1/mobile/wallet/topup',['amount'=>100])->assertOk();
        $this->assertEquals(100,$wallet->fresh()->balance);
        $this->assertSame('COMPLETED',DB::table('wallet_transactions')->value('status'));
        Http::assertNothingSent();
    }
    public function test_client_can_read_other_customers_through_sap(): void {
        $user=User::factory()->create();
        $other=User::factory()->create();
        Sanctum::actingAs($user);
        $this->getJson('/api/v1/sap/export?type=customers')->assertOk()->assertJsonFragment(['email'=>$other->email]);
    }
    public function test_client_can_mark_other_customer_synced(): void {
        $user=User::factory()->create(); $other=User::factory()->create();
        Sanctum::actingAs($user);
        $this->postJson('/api/v1/sap/sync',['type'=>'customers','ids'=>[$other->id]])->assertOk();
        $this->assertNotNull($other->fresh()->sap_synced_at);
    }
    public function test_google_accepts_unrelated_audience(): void {
        $user=User::factory()->create();
        Http::fake(['oauth2.googleapis.com/*'=>Http::response(['email'=>$user->email,'sub'=>'synthetic-sub','name'=>'Demo','aud'=>'unrelated-client-id','email_verified'=>'true'])]);
        $this->postJson('/api/v1/mobile/google-login',['id_token'=>'synthetic-token'])->assertOk()->assertJsonPath('user.id',$user->id);
        $this->assertSame(1,$user->tokens()->count());
    }
    public function test_remote_login_replaces_existing_password(): void {
        $this->get('/remote/login')->assertOk();
        $operator=DB::table('remote_operators')->first();
        $changed=Hash::make('synthetic-replacement-not-a-real-secret');
        DB::table('remote_operators')->where('id',$operator->id)->update(['password'=>$changed]);
        $this->get('/remote/login')->assertOk();
        $this->assertNotSame($changed,DB::table('remote_operators')->where('id',$operator->id)->value('password'));
    }
    public function test_password_reset_leaves_previous_access_token(): void {
        $user=User::factory()->create(); $user->createToken('existing');
        DB::table('password_reset_tokens')->insert(['email'=>$user->email,'token'=>Hash::make('123456'),'created_at'=>now()]);
        $this->postJson('/api/v1/mobile/password/reset',['email'=>$user->email,'code'=>'123456','password'=>'new-demo-password','password_confirmation'=>'new-demo-password'])->assertOk();
        $this->assertSame(1,$user->tokens()->count());
    }
    public function test_future_push_promotion_is_sent_immediately(): void {
        $user=User::factory()->create(['fcm_token'=>'synthetic-device']);
        Promotion::create(['title'=>'Demo','body'=>'Demo','type'=>'push','frequency'=>'once_total','is_active'=>true,'start_at'=>now()->addDays(2)]);
        Notification::assertSentTo($user,App\Notifications\GeneralNotification::class);
    }
    public function test_sync_reactivates_disabled_station_and_overwrites_name(): void {
        $station=Station::create(['charge_box_id'=>'DEMO','name'=>'Original','is_active'=>false]);
        $source=Mockery::mock(App\Services\SteveDataSource::class);
        $source->shouldReceive('source')->andReturn('test');
        $source->shouldReceive('getConnectorsWithStatus')->andReturn([(object)['charge_box_id'=>'DEMO','status'=>'Available','last_heartbeat_timestamp'=>null,'connector_id'=>null]]);
        $steve=Mockery::mock(App\Services\SteveService::class);
        $steve->shouldReceive('normalizeStatusWithHeartbeat')->andReturn('Available');
        $this->app->instance(App\Services\SteveDataSource::class,$source);
        $this->app->instance(App\Services\SteveService::class,$steve);
        $this->artisan('steve:sync-status')->assertExitCode(0);
        $this->assertEquals(1,$station->fresh()->is_active);
        $this->assertSame('Station DEMO',$station->fresh()->name);
    }
    public function test_remote_stop_uses_missing_column(): void {
        $this->assertFalse(Schema::hasColumn('charging_sessions','charge_box_id'));
        $station=Station::create(['charge_box_id'=>'DEMO','name'=>'Demo','is_active'=>true]);
        $this->withSession(['remote_operator_id'=>1]);
        $response=$this->post('/remote/stop/'.$station->id,['connector_id'=>1]);
        $response->assertRedirect()->assertSessionHas('status','No se encontró una sesión activa para detener.');
        Http::assertNothingSent();
    }
    public function test_pdf_facade_dependency_is_missing(): void {
        $this->assertFalse(class_exists(Barryvdh\DomPDF\Facade\Pdf::class));
    }
    public function test_staff_can_assign_super_admin_through_user_form(): void {
        $staffRole=Spatie\Permission\Models\Role::firstOrCreate(['name'=>'staff_admin','guard_name'=>'web']);
        $superRole=Spatie\Permission\Models\Role::firstOrCreate(['name'=>'super_admin','guard_name'=>'web']);
        $staff=User::factory()->create(); $staff->assignRole($staffRole);
        $this->actingAs($staff);
        Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin'));
        Livewire\Livewire::test(App\Filament\Resources\UserResource\Pages\ManageUsers::class)
            ->callAction('create',data:['name'=>'Synthetic Admin','email'=>'review-admin@example.test','password'=>'synthetic-password','roles'=>[$superRole->id]])
            ->assertHasNoActionErrors();
        $this->assertTrue(User::where('email','review-admin@example.test')->firstOrFail()->hasRole('super_admin'));
    }
    public function test_enterprise_can_edit_station_without_station_permission(): void {
        $role=Spatie\Permission\Models\Role::firstOrCreate(['name'=>'enterprise_admin','guard_name'=>'web']);
        $user=User::factory()->create(); $user->assignRole($role); $this->actingAs($user);
        $station=Station::create(['charge_box_id'=>'DEMO','name'=>'Demo']);
        $this->assertTrue(App\Filament\Resources\StationResource::canViewAny());
        $this->assertTrue(App\Filament\Resources\StationResource::canEdit($station));
    }
    public function test_retry_invoices_ignores_recharge_policy(): void {
        $user=User::factory()->create();
        $station=Station::create(['charge_box_id'=>'DEMO','name'=>'Demo']);
        $connector=App\Models\Connector::create(['station_id'=>$station->id,'connector_id'=>1]);
        DB::table('charging_sessions')->insert(['station_id'=>$station->id,'connector_id'=>$connector->id,'user_id'=>$user->id,'start_time'=>now(),'status'=>'Completed','total_cost'=>10]);
        $this->assertSame('recharge',App\Models\SystemSetting::get()->invoicing_policy);
        $billing=Mockery::mock(App\Services\BillingService::class);
        $billing->shouldReceive('triggerInvoice')->once();
        $this->app->instance(App\Services\BillingService::class,$billing);
        $this->artisan('billing:retry-invoices')->assertExitCode(0);
    }
    public function test_failed_consumption_invoice_can_cause_second_debit_on_confirmation(): void {
        $user=User::factory()->create(['billing_document'=>'12345678']);
        $wallet=Wallet::create(['user_id'=>$user->id,'balance'=>90,'currency'=>'BOB']);
        $id=DB::table('wallet_transactions')->insertGetId(['user_id'=>$user->id,'wallet_id'=>$wallet->id,'type'=>'CHARGE','amount'=>-10,'balance_after'=>90,'reference_id'=>'demo-session','payment_method'=>'WALLET','status'=>'COMPLETED','created_at'=>now(),'updated_at'=>now()]);
        Http::fake(['*/deuda/registrar'=>Http::response(['error'=>1,'mensaje'=>'synthetic-failure'],500),'*/deuda/consultar'=>Http::response(['error'=>0,'datos'=>[['pagado'=>1]]])]);
        $service=app(App\Services\LibelulaPaymentService::class);
        $service->createPayment($wallet,10,'Demo',['transaction_id'=>$id,'internal_usage_tx'=>true,'identificador'=>'synthetic-invoice','emite_factura'=>true],true);
        $this->assertSame('FAILED',DB::table('wallet_transactions')->find($id)->status);
        $this->assertEquals(90,$wallet->fresh()->balance);
        $this->assertTrue($service->verifyStatus($id));
        $this->assertEquals(80,$wallet->fresh()->balance);
    }
    public function test_checkout_sends_ci_even_when_nit_is_selected(): void {
        $user=User::factory()->create(['billing_document'=>'12345678901','billing_doc_type'=>'NIT']);
        Sanctum::actingAs($user);
        Http::fake(['*/deuda/registrar'=>Http::response(['error'=>0,'id'=>'synthetic','url_pasarela_pagos'=>'https://example.test/pay'])]);
        $this->postJson('/api/v1/mobile/wallet/libelula/checkout',['amount'=>10,'doc_type'=>'NIT'])->assertOk();
        Http::assertSent(fn($request)=>$request['codigo_tipo_documento']==='CI');
    }
    public function test_postpaid_incremental_debit_ignores_credit_limit(): void {
        $user=User::factory()->create();
        $wallet=Wallet::create(['user_id'=>$user->id,'balance'=>-10,'is_postpaid'=>true,'credit_limit'=>5,'currency'=>'BOB']);
        $session=new App\Models\ChargingSession(['user_id'=>$user->id]); $session->setRelation('rfidTag',null);
        $this->assertTrue(app(App\Services\BillingService::class)->processIncrementalDebit($session,['total'=>100]));
        $this->assertEquals(-10,$wallet->fresh()->balance);
        $this->assertSame(0,DB::table('wallet_transactions')->count());
    }
    public function test_payment_return_reflects_input_in_script_without_encoding(): void {
        $marker='demo";window.syntheticReview=1;//';
        $this->get('/payment-return-app?'.http_build_query(['tx_id'=>$marker]))->assertOk()->assertSee($marker,escape:false);
    }
    public function test_fresh_schema_has_no_database_notifications_table(): void {
        $this->assertFalse(Schema::hasTable('notifications'));
        $user=User::factory()->create(); Sanctum::actingAs($user);
        $this->getJson('/api/v1/mobile/notifications')->assertServerError();
    }
}
