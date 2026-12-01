<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    // Tests read .env, which may hold live MergePoint settings: no test sends a real request.
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        // Inviting a user sends mail; never through the SMTP server in .env.
        config(['mail.default' => 'array']);
    }

    // RefreshDatabase drops every table, and a DB_DATABASE already set in the terminal beats the one in
    // phpunit.xml. So the name is checked before any test can touch the database.
    public function createApplication()
    {
        $app = parent::createApplication();
        $database = $app['config']->get('database.connections.'.$app['config']->get('database.default').'.database');

        if (! str_ends_with((string) $database, '_test')) {
            throw new RuntimeException("Tests refused: the database is \"{$database}\", not a _test one. Open a new terminal.");
        }

        return $app;
    }
}
