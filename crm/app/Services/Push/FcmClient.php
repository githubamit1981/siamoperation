<?php

namespace App\Services\Push;

use Closure;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/** Sends one message through the Firebase Cloud Messaging HTTP v1 API. */
class FcmClient
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const CACHE_KEY = 'push.fcm.access_token';

    /** @var (Closure(): string)|null */
    private ?Closure $tokenProvider;

    /** @param (Closure(): string)|null $tokenProvider returns an OAuth access token; the default reads the service-account file */
    public function __construct(?Closure $tokenProvider = null)
    {
        $this->tokenProvider = $tokenProvider;
    }

    /** @param string $line the push line shown under the "Example Logistics" title */
    public function send(string $token, string $line, ?string $url, int $badge): FcmResult
    {
        $project = (string) config('push.project_id');

        $response = Http::withToken($this->accessToken())
            ->acceptJson()->asJson()->timeout(15)
            ->post("https://fcm.googleapis.com/v1/projects/{$project}/messages:send", $this->body($token, $line, $url, $badge));

        $status = $response->status();

        if ($response->successful()) {
            return new FcmResult(true, false, false, $status);
        }

        $errorStatus = (string) $response->json('error.status', '');

        // A wrong project id also answers 404 NOT_FOUND, so only an explicit UNREGISTERED detail means a dead token.
        $dead = $status === 404 && collect((array) $response->json('error.details', []))
            ->contains(fn ($d) => is_array($d) && ($d['errorCode'] ?? null) === 'UNREGISTERED');

        if ($status === 401) {
            Cache::forget(self::CACHE_KEY);
        }

        $retryable = ! $dead && ($status >= 500 || $status === 429);

        if (! $dead && ! $retryable) {
            Log::warning('FCM push refused', ['status' => $status, 'error' => $errorStatus]);
        }

        return new FcmResult(false, $dead, $retryable, $status);
    }

    /** @return array<string, mixed> */
    private function body(string $token, string $line, ?string $url, int $badge): array
    {
        return ['message' => [
            'token' => $token,
            'notification' => ['title' => 'Example Logistics', 'body' => $line],
            'data' => ['url' => $url ?? ''],
            'android' => ['notification' => ['notification_count' => $badge]],
            'apns' => ['payload' => ['aps' => ['badge' => $badge]]],
        ]];
    }

    private function accessToken(): string
    {
        if ($this->tokenProvider) {
            return ($this->tokenProvider)();
        }

        return Cache::remember(self::CACHE_KEY, now()->addMinutes(50), function () {
            $path = (string) config('push.credentials');

            if ($path === '' || ! is_file($path)) {
                throw new RuntimeException('FCM credentials file is not configured.');
            }

            $credentials = new ServiceAccountCredentials(self::SCOPE, json_decode((string) file_get_contents($path), true));
            $token = $credentials->fetchAuthToken()['access_token'] ?? null;

            if (! $token) {
                throw new RuntimeException('Could not get a Firebase access token.');
            }

            return $token;
        });
    }
}
