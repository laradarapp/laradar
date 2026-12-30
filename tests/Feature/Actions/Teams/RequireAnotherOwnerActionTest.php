<?php

declare(strict_types=1);

use App\Actions\Teams\ChangeRoleAction;
use App\Actions\Teams\RemoveMemberAction;
use App\DTOs\Teams\ChangeRoleDto;
use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

dataset('ways to lose an owner', [
    'demoting' => [fn (Team $team, User $user) => app(ChangeRoleAction::class)($team, $user, new ChangeRoleDto(TeamRole::Member))],
    'removing' => [fn (Team $team, User $user) => app(RemoveMemberAction::class)($team, $user)],
]);

it('keeps the only owner, and lets one of two go', function (Closure $lose): void {
    $owner = User::factory()->create();
    $team = Team::factory()->withMember($owner, TeamRole::Owner)->withMember($other = User::factory()->create())->create();
    $owners = fn (): array => $team->users()->wherePivot('role', 'owner')->pluck('users.id')->all();

    expect(fn () => $lose($team, $owner))
        ->toThrow(ValidationException::class, 'A team needs at least one owner. Make somebody else an owner first.')
        ->and($owners())->toBe([$owner->id]);

    // An owner of another team does not count.
    Team::factory()->withMember($other, TeamRole::Owner)->create();
    expect(fn () => $lose($team, $owner))->toThrow(ValidationException::class);

    app(ChangeRoleAction::class)($team, $other, new ChangeRoleDto(TeamRole::Owner));
    $lose($team, $owner);

    expect($owners())->toBe([$other->id]);
})->with('ways to lose an owner');

it('changes only this membership', function (): void {
    [$changed, $other] = User::factory(2)->create();
    [$team, $another] = Team::factory(2)->withMember($changed)->withMember($other)->create();

    app(ChangeRoleAction::class)($team, $changed, new ChangeRoleDto(TeamRole::Owner));

    expect(DB::table('team_user')->where('role', 'owner')->get(['team_id', 'user_id'])->map(fn (object $row): array => (array) $row)->all())
        ->toBe([['team_id' => $team->id, 'user_id' => $changed->id]]);

    app(ChangeRoleAction::class)($another, $changed, new ChangeRoleDto(TeamRole::Owner));
    app(RemoveMemberAction::class)($another, $other);

    expect(DB::table('team_user')->count())->toBe(3)
        ->and($another->users()->pluck('users.id')->all())->toBe([$changed->id])
        ->and(User::count())->toBe(2);
});

it('keeps an owner when two of them are lost at the same moment', function (Closure $lose): void {
    atTheSameMoment(
        prepare: function () use ($lose): array {
            [$first, $second] = User::factory(2)->create();
            $team = Team::factory()->withMember($first, TeamRole::Owner)->withMember($second, TeamRole::Owner)->create();
            $attempt = fn (int $userId): Closure => fn () => $lose(Team::findOrFail($team->id), User::findOrFail($userId));

            return [$team, [$attempt($first->id), $attempt($second->id)]];
        },
        assert: function (array $results): void {
            expect($results)->toEqualCanonicalizing(['done', ValidationException::class])
                ->and(DB::table('team_user')->where('role', 'owner')->count())->toBe(1);
        },
    );

    expect(User::count())->toBe(0);
})->with('ways to lose an owner');

it('leaves the default connection as it was, even when its rows cannot be deleted', function (): void {
    $default = config('database.default');

    $attempt = fn () => atTheSameMoment(
        prepare: function (): array {
            // The last table to be emptied, and it has no rows.
            DB::connection()->beforeExecuting(
                fn (string $sql) => $sql === 'delete from "cache"' ? throw new RuntimeException('The connection is lost.') : null,
            );

            return [Team::factory()->create(), []];
        },
        assert: fn (): null => null,
    );

    expect($attempt)->toThrow(RuntimeException::class, 'The connection is lost.')
        ->and(config('database.default'))->toBe($default)
        ->and(DB::getConnections())->not->toHaveKey('committed')
        ->and(Team::count())->toBe(0);
});
