<?php

namespace App\Services\WhatsApp;

use App\Enums\MessageType;
use App\Models\Attachment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use UnexpectedValueException;

class WhatsAppClient
{
    private function graphUrl(?string $version = null): string
    {
        $version ??= config('services.whatsapp.graph_api_version', 'v22.0');

        return "https://graph.facebook.com/{$version}";
    }

    private function request(string $operation): PendingRequest
    {
        return Http::withToken(config('services.whatsapp.access_token'))
            ->withAttributes(['whatsapp_operation' => $operation])
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(15);
    }

    public function sendMessage(string $to, string $body): Response
    {
        $phoneNumberId = config('services.whatsapp.phone_number_id');

        return $this->request('send_message')->retry(3, 1000)->post($this->graphUrl()."/{$phoneNumberId}/messages", [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => ltrim($to, '+'),
            'type' => 'text',
            'text' => [
                'preview_url' => false,
                'body' => $body,
            ],
        ]);
    }

    public function uploadMedia(Attachment $attachment): Response
    {
        $phoneNumberId = config('services.whatsapp.phone_number_id');
        $stream = Storage::disk($attachment->disk)->readStream($attachment->path);

        if (! is_resource($stream)) {
            throw new RuntimeException('Could not read the outbound WhatsApp attachment.');
        }

        try {
            return $this->request('media_upload')->timeout(35)
                ->attach('file', $stream, $attachment->original_filename, ['Content-Type' => $attachment->mime_type])
                ->post($this->graphUrl()."/{$phoneNumberId}/media", [
                    'messaging_product' => 'whatsapp',
                    'type' => $attachment->mime_type,
                ]);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function sendMedia(string $to, MessageType $type, string $mediaId, ?string $caption, ?string $filename): Response
    {
        $phoneNumberId = config('services.whatsapp.phone_number_id');
        $media = ['id' => $mediaId];

        if ($caption !== null && $type !== MessageType::Audio) {
            $media['caption'] = $caption;
        }

        if ($type === MessageType::Document && $filename !== null) {
            $media['filename'] = $filename;
        }

        return $this->request('send_media')->post($this->graphUrl()."/{$phoneNumberId}/messages", [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => ltrim($to, '+'),
            'type' => $type->value,
            $type->value => $media,
        ]);
    }

    /** @param array<string, string> $parameters */
    public function sendTemplate(string $to, string $name, string $language, array $parameters = []): Response
    {
        $phoneNumberId = config('services.whatsapp.phone_number_id');
        $template = ['name' => $name, 'language' => ['code' => $language]];

        if ($parameters !== []) {
            $template['components'] = [[
                'type' => 'body',
                'parameters' => array_map(
                    fn (string $key, string $text): array => ['type' => 'text', 'parameter_name' => $key, 'text' => $text],
                    array_keys($parameters),
                    array_values($parameters),
                ),
            ]];
        }

        return $this->request('send_template')->post($this->graphUrl()."/{$phoneNumberId}/messages", [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => ltrim($to, '+'),
            'type' => 'template',
            'template' => $template,
        ]);
    }

    /** @return array{value: ?string, status: ?int} */
    public function readPhoneNumberField(string $field): array
    {
        $phoneNumberId = rawurlencode((string) config('services.whatsapp.phone_number_id'));

        try {
            $version = config('services.whatsapp.health_graph_api_version');
            $response = $this->request($field)->timeout(6)->get($this->graphUrl($version).'/'.$phoneNumberId, ['fields' => $field]);
        } catch (ConnectionException) {
            return ['value' => null, 'status' => null];
        }

        $value = $response->successful() ? $response->json($field) : null;

        return ['value' => is_string($value) ? $value : null, 'status' => $response->status()];
    }

    public function getMediaMetadata(string $mediaId): Response
    {
        return $this->request('media_metadata')->get($this->graphUrl().'/'.rawurlencode($mediaId));
    }

    public function downloadMedia(string $url): Response
    {
        $destination = parse_url($url);

        if (($destination['scheme'] ?? null) !== 'https'
            || ! in_array($destination['host'] ?? null, ['lookaside.fbsbx.com', 'lookaside.facebook.com', 'graph.facebook.com'], true)) {
            throw new UnexpectedValueException('WhatsApp returned an unexpected media URL.');
        }

        return $this->request('media_download')->accept('*/*')->withoutRedirecting()->timeout(35)->get($url);
    }
}
