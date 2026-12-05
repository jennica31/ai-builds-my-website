<?php

namespace App\Services;

use App\Models\Business;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TavilySearchService
{
    private const GENERIC_NAME_STOPWORDS = [
        'the', 'and', 'of', 'in', 'at', 'by', 'for', 'a', 'an',
        'restaurant', 'bistro', 'cafe', 'hotel', 'salon', 'spa', 'studio',
        'company', 'solutions', 'services', 'technologies', 'tech', 'academy',
        'institute', 'coaching', 'centre', 'center', 'store', 'shop',
        'pvt', 'ltd', 'llp', 'llc', 'inc', 'co', 'india',
    ];

    public function isConfigured(): bool
    {
        return trim((string) config('services.tavily.api_key')) !== '';
    }

    /**
     * Perform a live web search via Tavily Search API (free tier: 1 credit per basic search).
     *
     * @return array{
     *   success: bool,
     *   has_results: bool,
     *   summary: string|null,
     *   chunks: list<array{title: string, url: string, snippet: string, score: float|null}>,
     *   discarded_irrelevant_count: int,
     *   queries: list<string>,
     *   error: string|null
     * }
     */
    public function searchBusiness(Business $business): array
    {
        $apiKey = trim((string) config('services.tavily.api_key'));
        if ($apiKey === '') {
            return [
                'success' => false,
                'has_results' => false,
                'summary' => null,
                'chunks' => [],
                'discarded_irrelevant_count' => 0,
                'queries' => [],
                'error' => 'Tavily API key is not configured in .env (TAVILY_API_KEY).',
            ];
        }

        $query = $this->buildQuery($business);
        $baseUrl = rtrim((string) config('services.tavily.base_url', 'https://api.tavily.com'), '/');
        $searchDepth = (string) config('services.tavily.search_depth', 'basic');
        $maxResults = max(1, min(10, (int) config('services.tavily.max_results', 5)));
        $timeout = max(5, (int) config('services.tavily.timeout', 20));

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json',
            ])
                ->timeout($timeout)
                ->post("{$baseUrl}/search", [
                    'query' => $query,
                    'search_depth' => $searchDepth === 'advanced' ? 'advanced' : 'basic',
                    'max_results' => $maxResults,
                    'include_answer' => false,
                    'include_raw_content' => false,
                ]);
        } catch (\Throwable $e) {
            Log::warning('Tavily search request exception', ['message' => $e->getMessage()]);

            return [
                'success' => false,
                'has_results' => false,
                'summary' => null,
                'chunks' => [],
                'discarded_irrelevant_count' => 0,
                'queries' => [$query],
                'error' => 'Unable to reach Tavily web search service right now. Please try again.',
            ];
        }

        if (! $response->successful()) {
            $status = $response->status();
            $detail = (string) data_get($response->json(), 'detail.error', data_get($response->json(), 'error', ''));
            Log::warning('Tavily API returned error status', ['status' => $status, 'detail' => $detail]);

            $error = match (true) {
                in_array($status, [401, 403], true) => 'Tavily API authentication failed. Please check TAVILY_API_KEY in .env.',
                in_array($status, [429, 432, 433], true) => 'Tavily free-tier rate limit or monthly credit allowance reached.',
                default => "Tavily search error (HTTP {$status}).",
            };

            return [
                'success' => false,
                'has_results' => false,
                'summary' => null,
                'chunks' => [],
                'discarded_irrelevant_count' => 0,
                'queries' => [$query],
                'error' => $error,
            ];
        }

        $body = $response->json();
        if (! is_array($body)) {
            return [
                'success' => false,
                'has_results' => false,
                'summary' => null,
                'chunks' => [],
                'discarded_irrelevant_count' => 0,
                'queries' => [$query],
                'error' => 'Invalid JSON response received from Tavily search API.',
            ];
        }

        $rawChunks = [];
        foreach ($body['results'] ?? [] as $item) {
            if (! is_array($item) || empty($item['url'])) {
                continue;
            }

            $rawChunks[] = [
                'title' => trim((string) ($item['title'] ?? $item['url'])),
                'url' => trim((string) $item['url']),
                'snippet' => trim((string) ($item['content'] ?? '')),
                'score' => isset($item['score']) ? (float) $item['score'] : null,
            ];
        }

        $relevantChunks = $this->filterRelevantChunks($business, $rawChunks);
        $discardedCount = count($rawChunks) - count($relevantChunks);

        $formattedBlocks = [];
        foreach ($relevantChunks as $idx => $chunk) {
            $n = $idx + 1;
            $formattedBlocks[] = "[Source {$n}] {$chunk['title']}\nURL: {$chunk['url']}\nSnippet: {$chunk['snippet']}";
        }

        return [
            'success' => true,
            'has_results' => $relevantChunks !== [],
            'summary' => $formattedBlocks !== [] ? implode("\n\n", $formattedBlocks) : null,
            'chunks' => $relevantChunks,
            'discarded_irrelevant_count' => $discardedCount,
            'queries' => [$query],
            'error' => null,
        ];
    }

    public function buildQuery(Business $business): string
    {
        $websiteHost = null;
        if ($business->website_url) {
            $host = parse_url($business->website_url, PHP_URL_HOST);
            if (is_string($host) && $host !== '') {
                $websiteHost = preg_replace('/^www\./i', '', $host);
            }
        }

        $parts = array_filter([
            '"' . trim($business->name) . '"',
            trim($business->city),
            $business->category ? trim($business->category) : null,
            $websiteHost ?: null,
        ]);

        return implode(' ', $parts);
    }

    /**
     * Discard unrelated city/neighborhood listings (e.g., other hotels or colleges) that do not match the business name or website domain.
     *
     * @param list<array{title: string, url: string, snippet: string, score: float|null}> $chunks
     * @return list<array{title: string, url: string, snippet: string, score: float|null}>
     */
    public function filterRelevantChunks(Business $business, array $chunks): array
    {
        $fullNameLower = strtolower(trim($business->name));
        $distinctiveTokens = $this->extractDistinctiveTokens($business->name);

        $websiteHost = null;
        if ($business->website_url) {
            $host = parse_url($business->website_url, PHP_URL_HOST);
            if (is_string($host) && $host !== '') {
                $websiteHost = strtolower((string) preg_replace('/^www\./i', '', $host));
            }
        }

        $relevant = [];
        foreach ($chunks as $chunk) {
            $haystack = strtolower($chunk['title'] . ' ' . $chunk['url'] . ' ' . $chunk['snippet']);

            if ($websiteHost !== null && str_contains(strtolower($chunk['url']), $websiteHost)) {
                $relevant[] = $chunk;
                continue;
            }

            if ($fullNameLower !== '' && str_contains($haystack, $fullNameLower)) {
                $relevant[] = $chunk;
                continue;
            }

            if ($distinctiveTokens !== []) {
                $matchedTokens = 0;
                foreach ($distinctiveTokens as $token) {
                    if (str_contains($haystack, $token)) {
                        $matchedTokens++;
                    }
                }

                // Require all distinctive tokens if <= 2, otherwise at least ceil(60%).
                $required = count($distinctiveTokens) <= 2
                    ? count($distinctiveTokens)
                    : (int) ceil(count($distinctiveTokens) * 0.6);

                if ($matchedTokens >= $required) {
                    $relevant[] = $chunk;
                }
            }
        }

        return $relevant;
    }

    /**
     * @return list<string>
     */
    private function extractDistinctiveTokens(string $name): array
    {
        $words = preg_split('/[^a-z0-9]+/i', strtolower($name)) ?: [];
        $tokens = [];

        foreach ($words as $w) {
            if (strlen($w) < 2 || in_array($w, self::GENERIC_NAME_STOPWORDS, true)) {
                continue;
            }
            $tokens[] = $w;
        }

        return array_values(array_unique($tokens));
    }
}
