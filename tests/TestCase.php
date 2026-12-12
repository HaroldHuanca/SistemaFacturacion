<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        // Dotenv may read inherited server variables before PHPUnit's environment values.
        foreach (['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'DB_URL' => ''] as $key => $value) {
            $_SERVER[$key] = $_ENV[$key] = $value;
        }

        $app = parent::createApplication();
        $config = $app->make('config');
        if ($config->get('database.default') !== 'sqlite'
            || $config->get('database.connections.sqlite.database') !== ':memory:'
            || $config->get('database.connections.sqlite.url')) {
            throw new RuntimeException('Las pruebas Laravel requieren SQLite en memoria.');
        }

        return $app;
    }
}
