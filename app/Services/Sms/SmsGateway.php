<?php

namespace App\Services\Sms;

use App\Models\SmsSetting;
use Illuminate\Support\Facades\Http;

/** Talks to any HTTP SMS company; the request is described in settings. */
class SmsGateway
{
    /** @return array{ok: bool, note: ?string, response: ?string} */
    public function send(SmsSetting $settings, string $phone, string $body): array
    {
        $values = [
            '{to}' => $phone,
            '{to_local}' => substr($phone, 2),
            '{message}' => $body,
            '{sender}' => (string) $settings->sender_id,
            '{api_key}' => (string) $settings->api_key,
        ];
        $fill = fn (?array $rows) => collect($rows)->filter(fn ($row) => filled($row['name'] ?? null))
            ->mapWithKeys(fn ($row) => [$row['name'] => strtr((string) ($row['value'] ?? ''), $values)])->all();

        try {
            $request = Http::timeout(15)->connectTimeout(8)->withoutRedirecting()->withHeaders($fill($settings->headers));
            $params = $fill($settings->params);
            $response = $settings->method === 'get'
                ? $request->get($settings->gateway_url, $params)
                : ($settings->body_type === 'json' ? $request->asJson() : $request->asForm())->post($settings->gateway_url, $params);
        } catch (\Throwable $e) {
            return ['ok' => false, 'note' => mb_substr('No answer: '.$this->redact($settings, $e->getMessage()), 0, 250), 'response' => null];
        }

        $text = $this->redact($settings, mb_substr(mb_scrub($response->body()), 0, 1000));
        if (! $response->successful()) {
            return ['ok' => false, 'note' => 'Gateway answered HTTP '.$response->status(), 'response' => $text];
        }
        if (filled($settings->success_text) && ! str_contains($response->body(), $settings->success_text)) {
            return ['ok' => false, 'note' => 'The answer does not contain the success text', 'response' => $text];
        }

        return ['ok' => true, 'note' => null, 'response' => $text];
    }

    private function redact(SmsSetting $settings, string $text): string
    {
        $key = (string) $settings->api_key;

        return $key === '' ? $text : str_replace([$key, urlencode($key), rawurlencode($key)], '***', $text);
    }
}
