<?php
namespace App\Services;

use App\Models\Business;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class WebResearchService
{
    public function research(Business $business): array
    {
        $query = trim(implode(' ', array_filter([$business->name, $business->city])));
        if ($query === '') {
            throw new RuntimeException('Add a business name and city, or provide a specific public link for research.');
        }

        $provider = config('services.search.provider', 'gemini');
        if (! in_array($provider, ['gemini', 'brave'], true)) {
            throw new RuntimeException('Unsupported SEARCH_PROVIDER. Choose gemini or brave.');
        }
        $key = config('services.search.key');
        if ($provider === 'gemini' || ($provider === 'brave' && ! $key)) {
            try {
                return app(GeminiService::class)->request(
                    'Search the web for this business. Identify distinct plausible matches, never merge identities. Include source links and addresses for each. User input: '.json_encode([
                        'name' => $business->name,
                        'city' => $business->city,
                        'description' => $business->description,
                        'known_facts' => $business->facts()->get(['fact_key', 'value_json']),
                    ]), [], true
                );
            } catch (RuntimeException $e) {
                if ($provider === 'brave' && ! $key) {
                    throw new RuntimeException('Web search could not run: Brave has no SEARCH_API_KEY and Gemini grounding is unavailable. Add a Brave key or retry Gemini search later.', 0, $e);
                }
                throw $e;
            }
        }
        $response = Http::withHeaders([
            'X-Subscription-Token' => $key,
            'Accept' => 'application/json',
        ])->timeout(20)->connectTimeout(8)->get('https://api.search.brave.com/res/v1/web/search', [
            'q' => mb_substr($query, 0, 500),
            'count' => 8,
            'result_filter' => 'web',
        ]);
        if (! $response->successful()) {
            throw new RuntimeException('Brave Search failed (HTTP '.$response->status().'). Check its key, quota and plan.');
        }
        $results = array_values(array_filter($response->json('web.results', []), fn ($r) =>
            is_string($r['url'] ?? null) && str_starts_with($r['url'], 'https://')
        ));
        if (! $results) {
            throw new RuntimeException('Search returned no public results. Add a specific business link or more identifying details.');
        }
        $results = array_slice($results, 0, 8);
        $chunks = array_map(fn ($r) => ['web' => ['uri' => $r['url'], 'title' => $r['title'] ?? $r['url']]], $results);
        $text = implode("\n", array_map(fn ($r) => 'Title: '.($r['title'] ?? '')."\nURL: ".$r['url']."\nSnippet: ".($r['description'] ?? ''), $results));
        return ['text' => $text, 'grounding' => ['groundingChunks' => $chunks, 'provider' => 'brave']];
    }
}
