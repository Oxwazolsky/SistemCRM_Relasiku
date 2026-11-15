<?php

use App\Models\Order;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        foreach (Order::where('status', 'dibatalkan')->cursor() as $order) {
            if ($order->opportunity && $order->opportunity->stage !== 'gagal') {
                $order->opportunity->update([
                    'stage' => 'gagal',
                    'lost_reason' => $order->cancellation_reason ?? 'Pesanan dibatalkan',
                    'closed_at' => $order->cancelled_at ?? $order->updated_at,
                ]);
            }
        }
    }

    public function down(): void
    {
        // No-op rollback
    }
};
