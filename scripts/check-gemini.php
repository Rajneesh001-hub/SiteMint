<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

try {
    $key = config('services.gemini.key');
    if (! $key) {
        throw new RuntimeException('GEMINI_API_KEY is missing from .env.');
    }
    $models = Illuminate\Support\Facades\Http::withHeaders(['x-goog-api-key' => $key])->timeout(15)->get('https://generativelanguage.googleapis.com/v1beta/models?pageSize=100');
    if ($models->successful()) {
        $names = array_slice(array_values(array_map(fn ($m) => str_replace('models/', '', $m['name']), array_filter($models->json('models', []), fn ($m) => in_array('generateContent', $m['supportedGenerationMethods'] ?? [])))), 0, 20);
        echo 'Models listed for this key: '.implode(', ', $names)."\n";
    } else {
        echo 'Model listing: HTTP '.$models->status()."\n";
    }
    $result = $app->make(App\Services\GeminiService::class)->request('Return a JSON object with exactly one field: {"ok": true}.');
    if (($result['ok'] ?? null) !== true) {
        fwrite(STDERR, "Gemini responded, but the JSON did not match the connectivity check.\n");
        exit(1);
    }
    echo "Gemini API key, model and JSON response: working.\n";
    try {
        $research = $app->make(App\Services\GeminiService::class)->request('Use Google Search to find the official Laravel framework website. Give a short answer with one citation.', [], true);
        $citations = count($research['grounding']['groundingChunks'] ?? []);
        echo 'Google Search grounding: '.($citations > 0 ? "working ($citations cited sources)" : 'no cited sources returned')."\n";
    } catch (Throwable $error) {
        echo 'Google Search grounding unavailable: '.$error->getMessage()."\n";
    }
} catch (Throwable $error) {
    fwrite(STDERR, "Gemini check failed: ".$error->getMessage()."\n");
    exit(1);
}
