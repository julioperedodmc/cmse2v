<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureCanViewReports;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Stage0PublicEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private const REPORT_ROUTES = [
        'filter-options',
        'dashboard-summary',
        'executive-summary',
        'aetn-billing',
        'operations',
        'operations/export',
        'client-balances',
        'rfid-dealerships',
        'vehicles',
    ];

    public function test_reports_reject_requests_without_token(): void
    {
        foreach (self::REPORT_ROUTES as $route) {
            $this->getJson("/api/v1/mobile/reports/{$route}")
                ->assertUnauthorized();
        }
    }

    public function test_reports_reject_app_users_without_permission(): void
    {
        $token = User::factory()->create()->createToken('app')->plainTextToken;

        foreach (self::REPORT_ROUTES as $route) {
            $this->withToken($token)
                ->getJson("/api/v1/mobile/reports/{$route}")
                ->assertForbidden();
        }
    }

    public function test_reports_accept_users_with_permission(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(EnsureCanViewReports::PERMISSION);
        $token = $user->createToken('portal')->plainTextToken;

        // Only the access check is asserted: the report queries target MySQL.
        $status = $this->withToken($token)
            ->getJson('/api/v1/mobile/reports/filter-options')
            ->getStatusCode();

        $this->assertNotContains($status, [401, 403]);
    }

    public function test_direct_topup_no_longer_credits_the_wallet(): void
    {
        $user = User::factory()->create(['billing_document' => '1234567']);
        $walletId = DB::table('wallets')->insertGetId([
            'user_id' => $user->id,
            'balance' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $token = $user->createToken('app')->plainTextToken;

        $response = $this->withToken($token)
            ->postJson('/api/v1/mobile/wallet/topup', ['amount' => 500]);

        $this->assertContains($response->getStatusCode(), [404, 405]);
        $this->assertEquals(0, (float) DB::table('wallets')->where('id', $walletId)->value('balance'));
        $this->assertSame(0, DB::table('wallet_transactions')->where('wallet_id', $walletId)->count());
    }

    public function test_public_diagnostic_scripts_are_gone(): void
    {
        foreach (['debug-db.php', 'test-db.php', 'fix-prefix.php', 'fix-transactions.php'] as $script) {
            $this->assertFileDoesNotExist(public_path($script));
        }
    }
}
