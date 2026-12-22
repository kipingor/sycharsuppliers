<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

/**
 * Sends SMS through Africa's Talking and WhatsApp templates through Meta's Cloud API.
 * Both methods throw when the provider does not accept the message.
 */
class TextMessenger
{
    /** @return array<int, string> channels that are switched on and have credentials */
    public function channels(): array
    {
        return array_keys(array_filter([
            'sms' => config('app.notifications.sms') && config('services.africastalking.api_key'),
            'whatsapp' => config('services.whatsapp.token') && config('services.whatsapp.phone_number_id'),
        ]));
    }

    /** Kenyan mobile number as 2547XXXXXXXX or 2541XXXXXXXX, or null when it is not one. */
    public function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        $digits = preg_replace('/^(?:254)?0?(?=[17]\d{8}$)/', '254', $digits);

        return preg_match('/^254[17]\d{8}$/', $digits) ? $digits : null;
    }

    public function sendSms(string $phone, string $message): void
    {
        $config = config('services.africastalking');
        $host = $config['username'] === 'sandbox' ? 'api.sandbox.africastalking.com' : 'api.africastalking.com';

        $result = Http::asForm()->acceptJson()->timeout(30)
            ->withHeaders(['apiKey' => $config['api_key']])
            ->post("https://{$host}/version1/messaging", array_filter([
                'username' => $config['username'],
                'to' => "+{$phone}",
                'message' => $message,
                'from' => $config['sender_id'],
            ]))
            ->throw()
            ->json('SMSMessageData');

        // A refused message still comes back as HTTP 201; only 100-102 mean it was accepted.
        $recipient = $result['Recipients'][0] ?? null;
        if (! in_array((int) ($recipient['statusCode'] ?? 0), [100, 101, 102], true)) {
            throw new \RuntimeException('SMS refused: '.($recipient['status'] ?? $result['Message'] ?? 'unknown reason'));
        }
    }

    /** @param array<int, string> $params values for {{1}}, {{2}}... in the approved template */
    public function sendWhatsApp(string $phone, string $template, array $params, string $pdf, string $filename): void
    {
        $config = config('services.whatsapp');
        $http = Http::baseUrl("https://graph.facebook.com/{$config['version']}/{$config['phone_number_id']}")
            ->withToken($config['token'])
            ->timeout(30)
            ->throw();

        $mediaId = (clone $http)
            ->attach('file', $pdf, $filename, ['Content-Type' => 'application/pdf'])
            ->post('/media', ['messaging_product' => 'whatsapp', 'type' => 'application/pdf'])
            ->json('id');

        $http->post('/messages', [
            'messaging_product' => 'whatsapp',
            'to' => $phone,
            'type' => 'template',
            'template' => [
                'name' => $template,
                'language' => ['code' => $config['language']],
                'components' => [
                    ['type' => 'header', 'parameters' => [
                        ['type' => 'document', 'document' => ['id' => $mediaId, 'filename' => $filename]],
                    ]],
                    ['type' => 'body', 'parameters' => array_map(
                        fn (string $text) => ['type' => 'text', 'text' => $text],
                        $params
                    )],
                ],
            ],
        ]);
    }
}
