<?php

namespace App\Jobs;

use App\Models\MobileDeviceToken;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SendPushNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public int $userId,
        public string $title,
        public string $body,
        public array $data = [],
    ) {}

    public function backoff(): array
    {
        return [15, 60, 180];
    }

    public function handle(): void
    {
        $credentialsPath = config('mobile.firebase_credentials') ?: env('FIREBASE_CREDENTIALS');
        if (empty($credentialsPath) || ! is_file($credentialsPath)) {
            return;
        }

        $tokens = MobileDeviceToken::query()
            ->where('user_id', $this->userId)
            ->get();

        if ($tokens->isEmpty()) {
            return;
        }

        $serviceAccount = json_decode((string) file_get_contents($credentialsPath), true);
        if (! is_array($serviceAccount) || empty($serviceAccount['project_id'])) {
            return;
        }

        $accessToken = $this->fetchGoogleAccessToken($serviceAccount);
        if (! $accessToken) {
            return;
        }

        $endpoint = sprintf(
            'https://fcm.googleapis.com/v1/projects/%s/messages:send',
            $serviceAccount['project_id']
        );

        $stringData = collect($this->data)
            ->mapWithKeys(fn ($v, $k) => [(string) $k => (string) $v])
            ->all();

        foreach ($tokens as $device) {
            try {
                $response = Http::withToken($accessToken)
                    ->timeout(10)
                    ->post($endpoint, [
                        'message' => [
                            'token' => $device->fcm_token,
                            'notification' => [
                                'title' => $this->title,
                                'body' => $this->body,
                            ],
                            'data' => $stringData,
                        ],
                    ]);

                if ($response->status() === 404 || str_contains($response->body(), 'UNREGISTERED')) {
                    $device->delete();
                }
            } catch (\Throwable $e) {
                Log::warning('FCM push delivery failed', [
                    'user_id' => $this->userId,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    private function fetchGoogleAccessToken(array $sa): ?string
    {
        if (empty($sa['client_email']) || empty($sa['private_key'])) {
            return null;
        }

        $now = time();
        $header = rtrim(strtr(base64_encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])), '+/', '-_'), '=');
        $claims = rtrim(strtr(base64_encode(json_encode([
            'iss' => $sa['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ])), '+/', '-_'), '=');

        $unsigned = "{$header}.{$claims}";
        $signature = '';
        if (! openssl_sign($unsigned, $signature, $sa['private_key'], OPENSSL_ALGO_SHA256)) {
            return null;
        }

        $jwt = $unsigned.'.'.rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');

        $res = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]);

        return $res->successful() ? $res->json('access_token') : null;
    }
}
