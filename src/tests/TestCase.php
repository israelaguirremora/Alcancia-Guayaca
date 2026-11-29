<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use RuntimeException;
use Tests\Support\TestDatabaseGuard;

abstract class TestCase extends BaseTestCase
{
    /**
     * Create the application and refuse to continue unless the default
     * connection points to a test database.
     *
     * This runs from setUp() before the testing traits (RefreshDatabase)
     * are set up, so no migration can touch a non-test database.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $config = $app['config'];
        $database = (string) $config->get('database.connections.'.$config->get('database.default').'.database');

        if (! TestDatabaseGuard::isSafeDatabaseName($database)) {
            throw new RuntimeException(
                "Pruebas abortadas: la base de datos conectada [{$database}] no termina en '"
                .TestDatabaseGuard::SUFFIX."'. Las pruebas solo pueden usar la base alcancia_guayaca_test."
            );
        }

        return $app;
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
