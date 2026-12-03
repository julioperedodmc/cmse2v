<?php

namespace Tests\Feature;

use App\Models\ChargingSession;
use App\Models\RfidTag;
use App\Models\Tariff;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A session exempted from the connection fee at the start (session_fee = 0 and a
 * symbolic debited_amount) must not be charged that fee when its cost is calculated.
 */
class GracePeriodSessionFeeTest extends TestCase
{
    use RefreshDatabase;

    private function sessionFee(float $sessionFee, float $debited): float
    {
        $session = new ChargingSession(['session_fee' => $sessionFee, 'start_time' => now()->subHour()]);
        $session->debited_amount = $debited;
        $session->setRelation('tariff', new Tariff([
            'price_session' => 2.5,
            'is_parking_fee_enabled' => true,
            'apply_fee_to_app' => true,
            'apply_discount_to_app' => false,
            'is_time_fee_enabled' => false,
            'b1_start' => '00:00:00',
            'b1_end' => '23:59:59',
            'b1_price_kwh' => 2,
        ]));
        $session->setRelation('rfidTag', (new RfidTag())->forceFill(['is_virtual' => true]));
        $session->setRelation('user', null);

        return app(BillingService::class)->calculateSessionCost($session, 10, now())['session_fee'];
    }

    public function test_exempt_session_is_not_charged_the_fee(): void
    {
        $this->assertSame(0.0, $this->sessionFee(0, 0.0001));
        $this->assertSame(0.0, $this->sessionFee(0, 12.5));
    }

    public function test_other_sessions_still_pay_it(): void
    {
        $this->assertSame(2.5, $this->sessionFee(2.5, 2.5));
        $this->assertSame(2.5, $this->sessionFee(0, 0));
    }
}
