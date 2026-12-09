<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$problems = [];
$public = in_array('--public', $argv, true);

try {
    Illuminate\Support\Facades\DB::select('SELECT 1');
    $tables = ['businesses', 'business_facts', 'sources', 'websites', 'media', 'jobs'];
    $missing = array_values(array_filter($tables, fn ($table) => ! Illuminate\Support\Facades\Schema::hasTable($table)));
    if ($missing) {
        $problems[] = 'Missing database tables: '.implode(', ', $missing).'. Run php artisan migrate.';
    } else {
        echo 'Database connection and application tables: working ('.config('database.default').").\n";
        $queued = Illuminate\Support\Facades\DB::table('jobs')->count();
        $oldest = Illuminate\Support\Facades\DB::table('jobs')->min('available_at');
        echo "Queued jobs: $queued.\n";
        if ($oldest && $oldest < time() - 120) {
            $problems[] = 'A job has waited over two minutes. Check that php artisan queue:work database is running.';
        }
    }
} catch (Throwable $e) {
    $problems[] = 'Database connection failed. Check MySQL and the DB_* values in .env.';
}

if (! config('services.gemini.key')) {
    $problems[] = 'GEMINI_API_KEY is missing.';
} else {
    echo 'Gemini key: configured; live API access not checked by this script.' . "\n";
}

$provider = config('services.search.provider');
if ($provider === 'brave' && ! config('services.search.key')) {
    echo 'Web search: Brave key missing; Gemini grounding fallback will be attempted.' . "\n";
} elseif ($provider === 'gemini' || ($provider === 'brave' && config('services.search.key'))) {
    echo 'Web search provider: '.$provider.' configured; live quota not checked.' . "\n";
} else {
    $problems[] = 'SEARCH_PROVIDER must be gemini or brave.';
}

if (! is_file(dirname(__DIR__).'/public/build/manifest.json')) {
    $problems[] = 'Frontend assets are missing. Run npm run build.';
} else {
    echo "Frontend assets: built.\n";
}

$url = (string) config('app.url');
if ($public && (! str_starts_with($url, 'https://') || preg_match('~^https?://(localhost|127\.0\.0\.1)(:|/|$)~', $url))) {
    $problems[] = 'APP_URL must be the public HTTPS domain for deployment.';
}
echo 'APP_URL: '.$url."\n";

foreach ($problems as $problem) fwrite(STDERR, 'ACTION: '.$problem."\n");
exit($problems ? 1 : 0);
