<?php

/**
 * HttpBanner.php
 *
 * Reads the start of a device's web page to learn its product name from the
 * page title and the Server header. One GET of "/" per device, at most 64 KB
 * read, short timeouts, never logs in and never sends a form or credentials.
 *
 * Certificate checks are off on purpose: almost every LAN device uses a self
 * signed certificate, and the page title is only used as a hint for the
 * device type. Nothing secret is sent, so a forged page could at worst
 * mislabel a device. The system proxy is bypassed: these are LAN addresses.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 *
 * @copyright  2026 Ahuva Enosh Varma
 */

namespace App\Services\Ahuva\Scan;

class HttpBanner
{
    private const int MAX_BYTES = 65536;

    /** @var array<int, string> */
    private array $bodies = [];

    /** @var array<int, array<string, string>> */
    private array $headers = [];

    public function __construct(
        private readonly int $timeoutSeconds = 4,
        private readonly int $concurrency = 8,
    ) {
    }

    /**
     * @param  array<string, string>  $targets  key => url, e.g. '10.0.0.5' => 'http://10.0.0.5/'
     * @return array<string, array{title: ?string, server: ?string, status: int}>
     */
    public function fetch(array $targets): array
    {
        if ($targets === [] || ! function_exists('curl_multi_init')) {
            return [];
        }

        $results = [];
        foreach (array_chunk($targets, max(1, $this->concurrency), true) as $chunk) {
            $multi = curl_multi_init();
            $handles = [];
            foreach ($chunk as $key => $url) {
                $handle = $this->handle($url);
                curl_multi_add_handle($multi, $handle);
                $handles[$key] = $handle;
            }

            do {
                $status = curl_multi_exec($multi, $running);
                if ($running) {
                    curl_multi_select($multi, 0.2);
                }
            } while ($running && $status === CURLM_OK);

            foreach ($handles as $key => $handle) {
                $id = spl_object_id($handle);
                $body = $this->bodies[$id] ?? '';
                $headers = $this->headers[$id] ?? [];
                $code = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
                if ($code > 0 || $body !== '') {
                    $results[$key] = [
                        'title' => self::extractTitle($body),
                        'server' => isset($headers['server']) ? mb_substr($headers['server'], 0, 120) : null,
                        'status' => $code,
                    ];
                }
                curl_multi_remove_handle($multi, $handle);
                unset($this->bodies[$id], $this->headers[$id]);
            }
            curl_multi_close($multi);
        }

        return $results;
    }

    private function handle(string $url): \CurlHandle
    {
        $handle = curl_init($url);
        $id = spl_object_id($handle);
        $this->bodies[$id] = '';
        $this->headers[$id] = [];

        curl_setopt_array($handle, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 2,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_PROXY => '',
            CURLOPT_NOPROXY => '*',
            CURLOPT_USERAGENT => 'Ahuva NMS device discovery',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_HEADERFUNCTION => function ($ch, string $header) use ($id): int {
                if (str_contains($header, ':')) {
                    [$name, $value] = explode(':', $header, 2);
                    $this->headers[$id][strtolower(trim($name))] = trim($value);
                }

                return strlen($header);
            },
            CURLOPT_WRITEFUNCTION => function ($ch, string $data) use ($id): int {
                $this->bodies[$id] .= $data;

                // a short count stops the transfer once enough of the page has been read
                return strlen($this->bodies[$id]) > self::MAX_BYTES ? 0 : strlen($data);
            },
        ]);

        return $handle;
    }

    /**
     * Pull the page title out of HTML.
     */
    public static function extractTitle(string $html): ?string
    {
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
            $title = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $title = (string) preg_replace('/\s+/', ' ', $title);

            return $title !== '' ? mb_substr($title, 0, 120) : null;
        }

        return null;
    }
}
