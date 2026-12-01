<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Marks Libélula recharges that were never paid as EXPIRED, so they stop showing as
 * pending. They are not deleted: if the user pays the old QR anyway, Libélula's
 * callback still confirms and credits an EXPIRED recharge.
 */
class ExpireStaleRecharges extends Command
{
    protected $signature = 'wallet:expire-stale-recharges {--days=7 : Age in days after which a pending recharge expires} {--dry-run : Only count, do not update}';
    protected $description = 'Marks unpaid Libélula recharges older than N days as EXPIRED';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));

        $query = DB::table('wallet_transactions')
            ->where('payment_method', 'LIBELULA')
            ->where('type', 'RECHARGE')
            ->where('status', 'PENDING')
            ->where('created_at', '<', now()->subDays($days));

        if ($this->option('dry-run')) {
            $this->info($query->count() . " pending Libélula recharges older than {$days} days would expire.");
            return self::SUCCESS;
        }

        $expired = $query->update(['status' => 'EXPIRED', 'updated_at' => now()]);

        Log::info('Expired stale Libélula recharges', ['count' => $expired, 'days' => $days]);
        $this->info("Expired {$expired} pending Libélula recharges older than {$days} days.");

        return self::SUCCESS;
    }
}
