<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    /**
     * Some tests reset the whole database. phpunit.xml leaves DB_* to .env, so running
     * `php artisan test` on a server would wipe its real database. Refuse to boot unless
     * the database is clearly a test one (CI: resisquare_ci, local: resisquare_qa_suite).
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $connection = $app['config']->get('database.default');
        $database = (string) $app['config']->get("database.connections.{$connection}.database");

        $isTestDatabase = $database === ':memory:'
            || preg_match('/(^|[_\-.])(test|testing|ci|qa)([_\-.]|$)|_test|test_/i', basename($database)) === 1;

        if (! $isTestDatabase) {
            fwrite(STDERR, "\nRefusing to run tests against database \"{$database}\". Use a test database, e.g. DB_DATABASE=resisquare_qa_suite.\n");
            exit(1);
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Tests must never reach real services. Unfaked HTTP-client calls fail loudly,
        // and the Stripe SDK points at a closed local port so any call fails fast offline.
        Http::preventStrayRequests();
        \Stripe\Stripe::$apiBase = 'http://127.0.0.1:9';
        config(['services.sms.enabled' => false]);
    }
}
