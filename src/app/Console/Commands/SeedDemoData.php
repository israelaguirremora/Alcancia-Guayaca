<?php

namespace App\Console\Commands;

use App\Demo\DemoData;
use App\Models\User;
use App\Ownership\Owner;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Invented demo data for one existing user, local environment only.
 * Additive and idempotent per user.
 */
class SeedDemoData extends Command
{
    protected $signature = 'demo:sembrar {correo : Correo del usuario que recibe los datos de demostración}';

    protected $description = 'Crea datos de demostración «Demo …» para un usuario (solo en el entorno local).';

    public function handle(DemoData $demo): int
    {
        if (! app()->environment('local')) {
            $this->error('demo:sembrar solo se ejecuta en el entorno local (entorno actual: '.app()->environment().').');

            return self::FAILURE;
        }

        $email = Str::lower(trim((string) $this->argument('correo')));
        $user = User::where('email', $email)->first();

        if ($user === null) {
            $this->error("No existe un usuario con el correo {$email}.");

            return self::FAILURE;
        }

        try {
            $messages = Owner::actAs($user, fn () => $demo->seed());
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($messages as $message) {
            $this->info($message);
        }

        return self::SUCCESS;
    }
}
