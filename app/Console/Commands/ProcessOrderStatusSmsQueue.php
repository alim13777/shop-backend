<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\OrderStatusSms;
use App\Services\MelipayamakSms;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProcessOrderStatusSmsQueue extends Command
{
    protected $signature = 'sms:process-order-status {--limit=20 : Maximum notifications to process in one run}';

    protected $description = 'Send queued order status SMS notifications sequentially.';

    public function handle(MelipayamakSms $sms): int
    {
        $limit = max(1, min(100, (int) $this->option('limit')));
        $processed = 0;

        while ($processed < $limit) {
            $notification = DB::transaction(function () {
                $staleBefore = now()->subMinutes(10);

                $item = OrderStatusSms::query()
                    ->where(function ($query) use ($staleBefore) {
                        $query->where(function ($ready) {
                            $ready->whereIn('status', ['pending', 'failed'])
                                ->where('attempts', '<', 5)
                                ->where('available_at', '<=', now());
                        })->orWhere(function ($stale) use ($staleBefore) {
                            $stale->where('status', 'processing')
                                ->where('reserved_at', '<', $staleBefore)
                                ->where('attempts', '<', 5);
                        });
                    })
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->first();

                if (! $item) {
                    return null;
                }

                $item->update([
                    'status' => 'processing',
                    'attempts' => $item->attempts + 1,
                    'reserved_at' => now(),
                    'last_error' => null,
                ]);

                return $item;
            });

            if (! $notification) {
                break;
            }

            $order = $notification->order_id
                ? Order::find($notification->order_id)
                : null;

            try {
                $sms->sendOrderStatusNotification(
                    $notification->recipient,
                    (int) $notification->order_number,
                    $notification->order_status,
                    $order
                );

                $notification->update([
                    'status' => 'sent',
                    'sent_at' => now(),
                    'reserved_at' => null,
                    'last_error' => null,
                ]);
                $this->info("Sent order status SMS #{$notification->id}.");
            } catch (Throwable $exception) {
                $attempts = (int) $notification->attempts;
                $failedPermanently = $attempts >= 5;
                $delayMinutes = min(60, 2 ** $attempts);

                $notification->update([
                    'status' => $failedPermanently ? 'failed' : 'pending',
                    'available_at' => now()->addMinutes($delayMinutes),
                    'reserved_at' => null,
                    'last_error' => mb_substr($exception->getMessage(), 0, 4000),
                ]);

                report($exception);
                $this->warn("Order status SMS #{$notification->id} failed (attempt {$attempts}/5).");
            }

            $processed++;
        }

        $this->line("Processed {$processed} order status SMS notification(s).");

        return self::SUCCESS;
    }
}
