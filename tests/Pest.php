<?php

use Laravel\Ranger\Collectors\Collector;
use Laravel\Ranger\Ranger;
use Laravel\Ranger\Tests\TestCase;
use Laravel\Surveyor\Analyzer\AnalyzedCache;

pest()
    ->extend(TestCase::class)
    ->in('Feature', 'Unit')
    ->beforeEach(function () {
        $this->app->resolving(Ranger::class, function (Ranger $ranger) {
            $ranger->setAppPaths($this->app->path());
            $ranger->setBasePaths($this->app->basePath());
        });

        $this->app->resolving(Collector::class, function (Collector $collector) {
            $collector->setAppPaths($this->app->path());
            $collector->setBasePaths($this->app->basePath());
        });
    });

// Mock Laravel 13 Eloquent attribute classes if running in Laravel 11/12 environment
if (! class_exists('Illuminate\Database\Eloquent\Attributes\Visible')) {
    require_once __DIR__.'/Mocks/Laravel13Attributes.php';
}

/**
 * Forget what earlier tests analyzed, except the files in vendor/: they are the
 * same for every test and slow to read again. SURVEYOR_COLD_TESTS=1 forgets
 * those too, which shows results that only hold on a warm cache.
 */
function forgetAnalysis(): void
{
    if (getenv('SURVEYOR_COLD_TESTS')) {
        AnalyzedCache::clear();

        return;
    }

    (function () {
        $vendor = dirname(__DIR__).'/vendor/';
        $kept = array_map(
            fn (array $entries) => array_filter($entries, fn ($path) => str_starts_with((string) $path, $vendor), ARRAY_FILTER_USE_KEY),
            ['cached' => static::$cached, 'fileTimes' => static::$fileTimes, 'dependencies' => static::$dependencies],
        );

        static::clear();

        foreach ($kept as $property => $entries) {
            static::$$property = $entries;
        }
    })->bindTo(null, AnalyzedCache::class)();
}
