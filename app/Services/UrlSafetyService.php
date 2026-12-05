<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class UrlSafetyService
{
    /**
     * Validate that a URL is public HTTP/HTTPS and does not target private/internal networks.
     *
     * @return array{safe: bool, reason: string|null, normalized_url: string|null}
     */
    public function validatePublicUrl(string $url, bool $resolveDns = true): array
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return ['safe' => false, 'reason' => 'URL cannot be empty.', 'normalized_url' => null];
        }

        $parts = parse_url($trimmed);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return ['safe' => false, 'reason' => 'Invalid URL structure.', 'normalized_url' => null];
        }

        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            return ['safe' => false, 'reason' => 'Only HTTP and HTTPS URLs are permitted.', 'normalized_url' => null];
        }

        $host = strtolower(trim($parts['host'], '[]'));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return ['safe' => false, 'reason' => 'Local or internal hostnames are blocked.', 'normalized_url' => null];
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            if (! $this->isPublicIp($host)) {
                return ['safe' => false, 'reason' => 'Private, loopback, or reserved IP addresses are blocked.', 'normalized_url' => null];
            }

            return ['safe' => true, 'reason' => null, 'normalized_url' => $trimmed];
        }

        if ($resolveDns) {
            $ips = $this->resolveHostIps($host);
            foreach ($ips as $ip) {
                if (! $this->isPublicIp($ip)) {
                    return ['safe' => false, 'reason' => 'Target domain resolves to a restricted network address.', 'normalized_url' => null];
                }
            }
        }

        return ['safe' => true, 'reason' => null, 'normalized_url' => $trimmed];
    }

    /**
     * Safely fetch a public URL without following unsafe redirects (SSRF-safe).
     *
     * @return array{success: bool, status: int|null, body: string|null, content_type: string|null, final_url: string, error: string|null}
     */
    public function safeFetch(string $url, int $timeoutSeconds = 15, int $maxRedirects = 3, int $maxBytes = 2097152): array
    {
        $currentUrl = trim($url);

        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            $check = $this->validatePublicUrl($currentUrl, true);
            if (! $check['safe']) {
                return [
                    'success' => false,
                    'status' => null,
                    'body' => null,
                    'content_type' => null,
                    'final_url' => $currentUrl,
                    'error' => $check['reason'],
                ];
            }

            try {
                /** @var Response $response */
                $response = Http::withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (compatible; AIBuildsMyWebsiteBot/1.0)',
                    'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                    'Accept-Language' => 'en-US,en;q=0.9',
                ])
                    ->timeout($timeoutSeconds)
                    ->connectTimeout(min(8, $timeoutSeconds))
                    ->withOptions(['allow_redirects' => false])
                    ->get($currentUrl);
            } catch (\Throwable $e) {
                return [
                    'success' => false,
                    'status' => null,
                    'body' => null,
                    'content_type' => null,
                    'final_url' => $currentUrl,
                    'error' => 'Connection failed or timed out while contacting the URL.',
                ];
            }

            $status = $response->status();

            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $location = $response->header('Location');
                if (! $location) {
                    return [
                        'success' => false,
                        'status' => $status,
                        'body' => null,
                        'content_type' => null,
                        'final_url' => $currentUrl,
                        'error' => 'Redirect response missing Location header.',
                    ];
                }

                $currentUrl = $this->resolveRedirectUrl($currentUrl, $location);
                continue;
            }

            $body = substr($response->body(), 0, $maxBytes);
            $contentType = $response->header('Content-Type');

            return [
                'success' => $response->successful(),
                'status' => $status,
                'body' => $body,
                'content_type' => $contentType,
                'final_url' => $currentUrl,
                'error' => $response->successful() ? null : "HTTP {$status} returned by target URL.",
            ];
        }

        return [
            'success' => false,
            'status' => null,
            'body' => null,
            'content_type' => null,
            'final_url' => $currentUrl,
            'error' => 'Too many redirects while retrieving URL.',
        ];
    }

    private function isPublicIp(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }

    /**
     * @return list<string>
     */
    private function resolveHostIps(string $host): array
    {
        $ips = [];
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                if (! empty($record['ip'])) {
                    $ips[] = $record['ip'];
                }
                if (! empty($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        if ($ips === []) {
            $ipv4 = @gethostbyname($host);
            if ($ipv4 !== $host && filter_var($ipv4, FILTER_VALIDATE_IP)) {
                $ips[] = $ipv4;
            }
        }

        return $ips;
    }

    private function resolveRedirectUrl(string $baseUrl, string $location): string
    {
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }

        $base = parse_url($baseUrl);
        $scheme = $base['scheme'] ?? 'https';
        $host = $base['host'] ?? '';
        $port = isset($base['port']) ? ':' . $base['port'] : '';

        if (str_starts_with($location, '//')) {
            return "{$scheme}:{$location}";
        }

        if (str_starts_with($location, '/')) {
            return "{$scheme}://{$host}{$port}{$location}";
        }

        $path = $base['path'] ?? '/';
        $dir = rtrim(dirname($path), '/\\');

        return "{$scheme}://{$host}{$port}{$dir}/{$location}";
    }
}

