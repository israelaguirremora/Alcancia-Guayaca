<?php

namespace App\Console\Commands;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Finance\DefaultCatalogService;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Create a user (there is no registration). The password is asked with
 * hidden input and confirmed; it is never an argument or an environment
 * variable. The new user gets a copy of the category catalog.
 */
class CreateUser extends Command
{
    use PasswordValidationRules, ProfileValidationRules;

    protected $signature = 'usuario:crear {nombre : Nombre de la persona} {correo : Correo con el que entrará}';

    protected $description = 'Crea un usuario y le copia el catálogo de categorías (pide la contraseña sin mostrarla).';

    public function handle(DefaultCatalogService $catalog): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Este comando necesita una terminal interactiva para pedir la contraseña sin mostrarla. Ejecútalo sin --no-interaction.');

            return self::FAILURE;
        }

        $data = [
            'name' => trim((string) $this->argument('nombre')),
            'email' => Str::lower(trim((string) $this->argument('correo'))),
        ];

        $profile = Validator::make($data, $this->profileRules());

        if ($profile->fails()) {
            return $this->reject($profile->errors()->all());
        }

        $data['password'] = (string) $this->secret('Contraseña');
        $data['password_confirmation'] = (string) $this->secret('Repite la contraseña');

        $password = Validator::make($data, ['password' => $this->passwordRules()]);

        if ($password->fails()) {
            return $this->reject($password->errors()->all());
        }

        $user = DB::transaction(function () use ($data, $catalog) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            $catalog->copyTo($user);

            return $user;
        });

        $this->info("Usuario creado: {$user->email}. Se le copió el catálogo de categorías.");

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $messages
     */
    private function reject(array $messages): int
    {
        foreach ($messages as $message) {
            $this->error($message);
        }

        return self::FAILURE;
    }
}
