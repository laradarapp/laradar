<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    config(['app.debug' => false]);
    $this->logged = [];
    Log::listen(function (MessageLogged $message): void {
        $this->logged[] = json_encode([$message->message, array_map(
            fn (mixed $value): string => $value instanceof Throwable ? (string) $value : json_encode($value),
            $message->context,
        )]);
    });
});

it('logs a failed query without its values, not even where PostgreSQL quotes them', function (Closure $query): void {
    Route::get('/failing', function () use ($query): void {
        $query();
    });

    $this->get('/failing')->assertServerError()->assertDontSee('secret');

    expect($this->logged)->toHaveCount(1)
        ->and($this->logged[0])->toContain('A query to PostgreSQL failed.')->toContain('sqlstate')->toContain('users')
        ->not->toContain('secret');
})->with([
    'a value that exists already' => [function (): void {
        User::factory()->create(['email' => 'secret@acme.example']);
        User::factory()->create(['email' => 'secret@acme.example']);
    }],
    'a value of the wrong type' => [fn () => DB::table('users')->where('id', 'secret')->get()],
    'a column that does not exist' => [fn () => DB::table('users')->where('missing', 'secret')->get()],
]);

it('keeps the values out of the message of the exception too', function (): void {
    expect(fn () => DB::table('users')->where('missing', 'secret')->get())
        ->toThrow(fn (QueryException $exception) => expect($exception->getMessage())->toContain('"missing" = ?')->not->toContain('secret'));
});

it('says why PostgreSQL cannot be reached', function (): void {
    config(['database.connections.unreachable' => [...config('database.connections.pgsql'), 'port' => 1]]);
    Route::get('/failing', fn () => DB::connection('unreachable')->table('users')->where('name', 'secret')->get());

    $this->get('/failing')->assertServerError();

    expect($this->logged)->toHaveCount(1)
        ->and($this->logged[0])->toContain('port 1')->not->toContain('secret');
});
