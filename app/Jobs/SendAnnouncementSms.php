<?php

namespace App\Jobs;

use App\Models\AnnouncementSmsDelivery;
use App\Services\AnnouncementSmsSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendAnnouncementSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $deliveryId, public string $queueToken) {}

    public function handle(AnnouncementSmsSender $sender): void
    {
        $delivery = AnnouncementSmsDelivery::query()
            ->whereKey($this->deliveryId)
            ->where('queue_token', $this->queueToken)
            ->first();

        if (! $delivery) {
            return;
        }

        if (! config('services.unisms.enabled', false)
            || blank(config('services.unisms.secret_key'))
            || blank(config('services.unisms.sender_id'))) {
            AnnouncementSmsDelivery::query()
                ->whereKey($this->deliveryId)
                ->where('queue_token', $this->queueToken)
                ->where('status', 'Prepared')
                ->update(['queue_token' => null]);

            Log::warning('Announcement SMS was not submitted because the service is disabled or not configured.', [
                'delivery_id' => $this->deliveryId,
            ]);

            return;
        }

        $sender->send($delivery, $this->queueToken);
    }

    public function failed(?Throwable $exception): void
    {
        AnnouncementSmsDelivery::query()
            ->whereKey($this->deliveryId)
            ->where('queue_token', $this->queueToken)
            ->where('status', 'Prepared')
            ->whereNull('attempt_started_at')
            ->update([
                'queue_token' => null,
                'status' => 'Failed',
                'failure_reason' => 'SMS processing could not be started.',
            ]);
    }
}
