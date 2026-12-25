<?php

/*
 * This program is free software: you can redistribute it and/or modify it
 * under the terms of the GNU General Public License as published by the
 * Free Software Foundation, either version 3 of the License, or (at your
 * option) any later version.  Please see LICENSE.txt at the top level of
 * the source code distribution for details.
 */

/**
 * WhatsApp alert transport (WhatsApp Business Cloud API).
 *
 * Sends alerts to one or more phone numbers through Meta's Cloud API.
 * WhatsApp only delivers free-form text to numbers that wrote to the business
 * number in the last 24 hours; for alerts at any time use an approved message
 * template with one body parameter, which receives the alert text.
 *
 * @copyright  2026 Ahuva Enosh Varma
 * @license    GPL
 */

namespace LibreNMS\Alert\Transport;

use LibreNMS\Alert\Transport;
use LibreNMS\Exceptions\AlertTransportDeliveryException;
use LibreNMS\Util\Http;

class Whatsapp extends Transport
{
    protected string $name = 'WhatsApp';

    /** WhatsApp limits a text message to 4096 characters and a template parameter to 1024. */
    private const int TEXT_LIMIT = 4096;
    private const int PARAMETER_LIMIT = 1024;

    public function deliverAlert(array $alert_data): bool
    {
        $version = trim((string) ($this->config['whatsapp-api-version'] ?? '')) ?: 'v21.0';
        $phoneId = trim((string) ($this->config['whatsapp-phone-id'] ?? ''));
        $url = 'https://graph.facebook.com/' . rawurlencode($version) . '/' . rawurlencode($phoneId) . '/messages';
        $text = self::alertText($alert_data);

        foreach (self::recipients((string) ($this->config['whatsapp-to'] ?? '')) as $to) {
            $data = $this->message($to, $text);

            $res = Http::client()
                ->withToken((string) ($this->config['whatsapp-token'] ?? ''))
                ->post($url, $data);

            if (! $res->successful()) {
                throw new AlertTransportDeliveryException($alert_data, $res->status(), $res->body(), $text, $data);
            }
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function message(string $to, string $text): array
    {
        $message = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
        ];

        $template = trim((string) ($this->config['whatsapp-template'] ?? ''));
        if ($template === '') {
            return $message + [
                'type' => 'text',
                'text' => ['preview_url' => false, 'body' => mb_substr($text, 0, self::TEXT_LIMIT)],
            ];
        }

        // template parameters may not contain new lines, tabs or more than four spaces in a row
        $parameter = (string) preg_replace(['/[\r\n\t]+/', '/ {4,}/'], [' | ', '   '], $text);

        return $message + [
            'type' => 'template',
            'template' => [
                'name' => $template,
                'language' => ['code' => trim((string) ($this->config['whatsapp-language'] ?? '')) ?: 'en_US'],
                'components' => [[
                    'type' => 'body',
                    'parameters' => [['type' => 'text', 'text' => mb_substr($parameter, 0, self::PARAMETER_LIMIT)]],
                ]],
            ],
        ];
    }

    /**
     * Phone numbers in international format, digits only (+91 98765 43210 -> 919876543210).
     *
     * @return string[]
     */
    public static function recipients(string $value): array
    {
        $numbers = [];
        foreach (preg_split('/[,;\r\n]+/', trim($value)) ?: [] as $number) {
            $digits = preg_replace('/\D+/', '', $number);
            if ($digits !== null && strlen($digits) >= 7) {
                $numbers[$digits] = $digits;
            }
        }

        return array_values($numbers);
    }

    /**
     * The alert title and message as plain text.
     */
    public static function alertText(array $alert_data): string
    {
        $title = trim(strip_tags((string) ($alert_data['title'] ?? '')));
        $msg = trim(html_entity_decode(strip_tags((string) ($alert_data['msg'] ?? '')), ENT_QUOTES | ENT_HTML5));

        if ($msg === '' || $msg === $title) {
            return $title;
        }

        return $title === '' ? $msg : $title . "\n\n" . $msg;
    }

    public static function configTemplate(): array
    {
        return [
            'config' => [
                [
                    'title' => 'Phone number ID',
                    'name' => 'whatsapp-phone-id',
                    'descr' => 'The Phone number ID of your WhatsApp Business number (Meta for Developers, WhatsApp, API Setup). This is not the phone number itself.',
                    'type' => 'text',
                ],
                [
                    'title' => 'Access token',
                    'name' => 'whatsapp-token',
                    'descr' => 'A permanent access token of a system user with the whatsapp_business_messaging permission.',
                    'type' => 'password',
                ],
                [
                    'title' => 'Send to',
                    'name' => 'whatsapp-to',
                    'descr' => 'Phone numbers in international format, separated by commas (example: +91 98765 43210, +971 50 123 4567).',
                    'type' => 'text',
                ],
                [
                    'title' => 'Message template',
                    'name' => 'whatsapp-template',
                    'descr' => 'Optional: name of an approved template with one body parameter ({{1}}) for the alert text. Needed to reach people who have not messaged your business number in the last 24 hours. Leave empty to send plain text.',
                    'type' => 'text',
                ],
                [
                    'title' => 'Template language',
                    'name' => 'whatsapp-language',
                    'descr' => 'Language code of the template (default en_US).',
                    'type' => 'text',
                    'default' => 'en_US',
                ],
                [
                    'title' => 'API version',
                    'name' => 'whatsapp-api-version',
                    'descr' => 'Graph API version (default v21.0).',
                    'type' => 'text',
                    'default' => 'v21.0',
                ],
            ],
            'validation' => [
                'whatsapp-phone-id' => 'required|regex:/^\d+$/',
                'whatsapp-token' => 'required|string',
                'whatsapp-to' => 'required|string',
                'whatsapp-template' => 'nullable|regex:/^[a-z0-9_]+$/',
                'whatsapp-language' => 'nullable|regex:/^[a-zA-Z_]{2,10}$/',
                'whatsapp-api-version' => 'nullable|regex:/^v\d+\.\d+$/',
            ],
        ];
    }
}
