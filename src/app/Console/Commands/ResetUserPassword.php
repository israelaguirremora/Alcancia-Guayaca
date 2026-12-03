<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Give a user a temporary password (printed once), force a change on the
 * next sign-in and end that user's active sessions (only that user's).
 */
class ResetUserPassword extends Command
{
    /** No ambiguous characters: no 0, O, 1, l or I. */
    public const ALPHABET = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const LENGTH = 16;

    protected $signature = 'usuario:restablecer-clave {correo : Correo del usuario}';

    protected $description = 'Genera una clave temporal, obliga a cambiarla al entrar y cierra las sesiones del usuario.';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('correo')));
        $user = User::where('email', $email)->first();

        if ($user === null) {
            $this->error("No existe un usuario con el correo {$email}.");

            return self::FAILURE;
        }

        $temporary = self::generate();

        DB::transaction(function () use ($user, $temporary) {
            $user->forceFill([
                'password' => $temporary,
                'must_change_password' => true,
                'remember_token' => null,
            ])->save();

            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        });

        $this->line("Clave temporal para {$user->email} (se muestra una sola vez): {$temporary}");
        $this->line('Al entrar deberá cambiarla. Sus sesiones abiertas se cerraron.');

        return self::SUCCESS;
    }

    public static function generate(): string
    {
        $password = '';
        $last = strlen(self::ALPHABET) - 1;

        for ($i = 0; $i < self::LENGTH; $i++) {
            $password .= self::ALPHABET[random_int(0, $last)];
        }

        return $password;
    }
}
