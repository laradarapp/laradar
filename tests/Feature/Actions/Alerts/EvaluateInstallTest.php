<?php

declare(strict_types=1);

use App\Actions\Alerts\EvaluateInstallAction;
use App\DTOs\Alerts\InstallStateDto;
use App\Models\AlertFinding;
use App\Services\ClickHouse\ClickHouse;
use App\Services\Spool\Spool;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->hour = CarbonImmutable::now()->startOfHour();
    $this->travelTo($this->hour->addMinutes(55));
    config(['laradar.operator_email' => 'ops@example.com']);
    File::ensureDirectoryExists($this->spoolPath());
    DB::table('alert_notifier')->update(['ran_at' => now()]);

    $this->look = fn (): InstallStateDto => app(EvaluateInstallAction::class)();
    $this->fill = fn () => $this->freeBytes = Spool::LEAST_FLOOR_BYTES - 1;
    $this->empty = fn () => $this->freeBytes = 1_000_000_000_000;
    $this->behindAt = fn (): ?string => DB::table('alert_notifier')->value('behind_at');
});

it('confirms a fact once it has lasted five minutes, and keeps one finding while it lasts', function (): void {
    ($this->fill)();
    ($this->look)();
    $this->travel(4)->minutes();
    ($this->look)();
    expect(AlertFinding::sole())->confirmed_at->toBeNull()->subject->toBe(InstallStateDto::REFUSING)->environment_id->toBeNull();

    foreach (range(1, 5) as $round) {
        $this->travel(20)->minutes();
        ($this->look)();
    }

    expect(AlertFinding::sole())->confirmed_at->not->toBeNull()->ended_at->toBeNull()->hour->toEqual($this->hour);
});

it('forgets a fact that is gone before, and finds one again an hour after its end', function (): void {
    ($this->fill)();
    ($this->look)();
    ($this->empty)();
    $this->travel(1)->minutes();
    ($this->look)();
    expect(AlertFinding::count())->toBe(0);

    ($this->fill)();
    ($this->look)();
    $this->travel(5)->minutes();
    ($this->look)();
    ($this->empty)();
    ($this->look)();
    expect(AlertFinding::sole()->ended_at)->not->toBeNull();

    ($this->fill)();
    $this->travel(59)->minutes();
    ($this->look)();
    expect(AlertFinding::count())->toBe(1);
    $this->travel(1)->minutes();
    ($this->look)();
    $this->travel(5)->minutes();
    ($this->look)();
    expect(AlertFinding::query()->whereNotNull('confirmed_at')->count())->toBe(2);
});

it('writes nothing without an address, and ends what was found when it goes', function (): void {
    ($this->fill)();
    ($this->look)();
    $this->travel(5)->minutes();
    ($this->look)();
    config(['laradar.operator_email' => '']);
    ($this->look)();
    expect(AlertFinding::sole()->ended_at)->not->toBeNull();

    $this->travel(2)->hours();
    ($this->look)();
    expect(AlertFinding::count())->toBe(1);
});

it('changes nothing about a fact that it cannot find out', function (): void {
    ($this->fill)();
    ($this->look)();
    $this->travel(5)->minutes();
    $this->freeBytes = false;
    ($this->look)();
    expect(AlertFinding::sole()->confirmed_at)->toBeNull();

    ($this->fill)();
    ($this->look)();
    $this->freeBytes = false;
    ($this->look)();
    expect(AlertFinding::sole())->confirmed_at->not->toBeNull()->ended_at->toBeNull();
});

it('remembers when the install was behind, or the notifier away', function (Closure $change, bool $isBehind): void {
    $change($this);
    ($this->look)();

    expect(($this->behindAt)())->toBe($isBehind ? now()->toDateTimeString() : null);
})->with([
    'well' => [fn () => null, false],
    'refusing' => [fn ($test) => ($test->fill)(), true],
    'quarantine only' => [fn ($test) => $test->setAsideRecords([[1, 'x']]), false],
    'ClickHouse away' => [function (): void {
        config(['laradar.clickhouse.port' => 1]);
        app()->forgetInstance(ClickHouse::class);
    }, true],
    'never run' => [fn () => DB::table('alert_notifier')->update(['ran_at' => null]), true],
    'away for eleven minutes' => [fn () => DB::table('alert_notifier')->update(['ran_at' => now()->subMinutes(11)]), true],
    'away for nine' => [fn () => DB::table('alert_notifier')->update(['ran_at' => now()->subMinutes(9)]), false],
]);
