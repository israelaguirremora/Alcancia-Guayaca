<?php

use App\Console\Commands\ResetUserPassword;
use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

const NEW_PASSWORD = 'clave-segura-123';

// --- usuario:crear ---

it('creates a user with a hidden, confirmed password and copies the catalog only to that user', function () {
    $other = User::factory()->create();

    $this->artisan('usuario:crear', ['nombre' => 'Ana Pérez', 'correo' => ' Ana@Example.com '])
        ->expectsQuestion('Contraseña', NEW_PASSWORD)
        ->expectsQuestion('Repite la contraseña', NEW_PASSWORD)
        ->expectsOutputToContain('Usuario creado: ana@example.com.')
        ->assertSuccessful();

    $user = User::where('email', 'ana@example.com')->sole();

    expect($user->name)->toBe('Ana Pérez')
        ->and(Hash::check(NEW_PASSWORD, $user->password))->toBeTrue()
        ->and($user->refresh()->must_change_password)->toBeFalse()
        ->and(Category::acrossAllUsers()->where('user_id', $user->id)->count())->toBe(20)
        ->and(Category::acrossAllUsers()->where('user_id', $other->id)->count())->toBe(0);
});

it('rejects an email that already exists', function () {
    User::factory()->create(['email' => 'ana@example.com']);

    $this->artisan('usuario:crear', ['nombre' => 'Ana', 'correo' => 'ANA@example.com'])
        ->expectsOutputToContain('Ese correo ya está en uso.')
        ->assertFailed();

    expect(User::count())->toBe(1);
});

it('rejects a password that does not follow the rules or does not match', function () {
    $this->artisan('usuario:crear', ['nombre' => 'Ana', 'correo' => 'ana@example.com'])
        ->expectsQuestion('Contraseña', NEW_PASSWORD)
        ->expectsQuestion('Repite la contraseña', 'otra-clave-123')
        ->expectsOutputToContain('La confirmación de contraseña no coincide.')
        ->assertFailed();

    expect(User::count())->toBe(0);
});

it('refuses to run without an interactive terminal', function () {
    $this->artisan('usuario:crear', ['nombre' => 'Ana', 'correo' => 'ana@example.com', '--no-interaction' => true])
        ->expectsOutputToContain('Este comando necesita una terminal interactiva')
        ->assertFailed();

    expect(User::count())->toBe(0);
});

// --- usuario:restablecer-clave ---

function sessionRow(string $id, ?int $userId): void
{
    DB::table('sessions')->insert([
        'id' => $id, 'user_id' => $userId, 'ip_address' => '127.0.0.1', 'user_agent' => 'test',
        'payload' => '', 'last_activity' => time(),
    ]);
}

it('prints a temporary password once, forces a change and ends only that user sessions', function () {
    $user = User::factory()->create(['email' => 'ana@example.com']);
    $other = User::factory()->create();
    sessionRow('ana-1', $user->id);
    sessionRow('ana-2', $user->id);
    sessionRow('otro-1', $other->id);
    sessionRow('invitado', null);

    expect(Artisan::call('usuario:restablecer-clave', ['correo' => 'ANA@example.com']))->toBe(0);

    $output = Artisan::output();
    preg_match('/se muestra una sola vez\): (\S+)/', $output, $match);
    $temporary = $match[1] ?? '';

    expect($temporary)->toMatch('/^['.preg_quote(ResetUserPassword::ALPHABET, '/').']{16}$/')
        ->and($temporary)->not->toMatch('/[0O1lI]/')
        ->and(substr_count($output, $temporary))->toBe(1)
        ->and(Hash::check($temporary, $user->refresh()->password))->toBeTrue()
        ->and($user->must_change_password)->toBeTrue()
        ->and(DB::table('sessions')->pluck('id')->sort()->values()->all())->toBe(['invitado', 'otro-1']);
});

it('never uses ambiguous characters in temporary passwords', function () {
    foreach (range(1, 50) as $ignored) {
        expect(ResetUserPassword::generate())->toMatch('/^[a-km-zA-HJ-NP-Z2-9]{16}$/');
    }
});

it('reports an unknown email', function () {
    $this->artisan('usuario:restablecer-clave', ['correo' => 'nadie@example.com'])
        ->expectsOutputToContain('No existe un usuario con el correo nadie@example.com.')
        ->assertFailed();
});
