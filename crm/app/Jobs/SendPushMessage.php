<?php

namespace App\Jobs;

use App\Models\AppDevice;
use App\Services\Push\FcmClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Sends one push to one phone. A dead token is cleared and not retried; server trouble is retried. */
class SendPushMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 60;

    /** @param string $title the push line (shown as the message under "Example Logistics") */
    public function __construct(public int $deviceId, public string $title, public ?string $url, public int $badge)
    {
    }

    public function handle(FcmClient $fcm): void
    {
        $device = AppDevice::find($this->deviceId);

        if (! $device || ! $device->push_token || $device->revoked_at) {
            return;
        }

        $result = $fcm->send($device->push_token, $this->title, $this->url, $this->badge);

        if ($result->tokenDead) {
            $device->forceFill(['push_token' => null])->save();

            return;
        }

        if ($result->retryable) {
            $this->release($this->backoff);
        }
    }
}
