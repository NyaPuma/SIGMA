<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Session storage connection defaults.
 *
 * `infrastructure` is a database module name. It is right for the database
 * session driver (the sessions table lives there), but the Redis driver
 * passes the value to Redis::connection(), where `infrastructure` does not
 * exist and every request fails.
 */
final class SessionConfigTest extends TestCase
{
    /** @var array<string, string|null> */
    private array $original = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['SESSION_DRIVER', 'SESSION_CONNECTION'] as $key) {
            $this->original[$key] = $_SERVER[$key] ?? null;
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->original as $key => $value) {
            if ($value === null) {
                unset($_SERVER[$key], $_ENV[$key]);
            } else {
                $_SERVER[$key] = $value;
                $_ENV[$key] = $value;
            }
        }

        parent::tearDown();
    }

    #[Test]
    public function redis_session_driver_defaults_to_the_redis_connection(): void
    {
        $_SERVER['SESSION_DRIVER'] = 'redis';
        unset($_SERVER['SESSION_CONNECTION'], $_ENV['SESSION_CONNECTION']);

        /** @var array<string, mixed> $config */
        $config = require base_path('config/session.php');

        $this->assertSame('default', $config['connection']);
    }

    #[Test]
    public function database_session_driver_keeps_the_infrastructure_connection(): void
    {
        $_SERVER['SESSION_DRIVER'] = 'database';
        unset($_SERVER['SESSION_CONNECTION'], $_ENV['SESSION_CONNECTION']);

        /** @var array<string, mixed> $config */
        $config = require base_path('config/session.php');

        $this->assertSame('infrastructure', $config['connection']);
    }

    #[Test]
    public function an_explicit_session_connection_wins(): void
    {
        $_SERVER['SESSION_DRIVER'] = 'redis';
        $_SERVER['SESSION_CONNECTION'] = 'cache';

        /** @var array<string, mixed> $config */
        $config = require base_path('config/session.php');

        $this->assertSame('cache', $config['connection']);
    }
}
