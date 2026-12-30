<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->freezeSecond();

    $user = User::factory()->create();
    $team = Team::factory()->withMember($user)->create();
    Environment::factory()->for($team)->create();

    $this->expectPipeline = fn (?array $expected) => $this->actingAs($user)->get("/teams/{$team->id}/environments")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('pipeline', $expected));

    $this->waitFor = function (int $seconds): string {
        $file = $this->spoolPath('incoming/'.implode('_', $this->acceptBatch(recentBatch())).'.gz');
        touch($file, (int) now()->timestamp - $seconds);

        return $file;
    };
});

it('warns once the oldest batch has waited for more than five minutes', function (): void {
    ($this->expectPipeline)(null);

    $file = ($this->waitFor)(300);
    ($this->expectPipeline)(null);

    $this->travel(1)->second();
    ($this->expectPipeline)(['behind' => '5 minutes', 'quarantined' => 0]);

    unlink($file);
    ($this->expectPipeline)(null);
});

it('warns about a quarantined drain batch until it is gone', function (): void {
    $directory = $this->spoolPath('quarantine/'.Str::uuid7());
    File::ensureDirectoryExists($directory);
    ($this->expectPipeline)(['behind' => null, 'quarantined' => 1]);

    rmdir($directory);
    ($this->expectPipeline)(null);
});

it('warns about records that were set aside until they are gone', function (): void {
    $batch = $this->setAsideRecords([[1, 'x']]);
    ($this->expectPipeline)(['behind' => null, 'quarantined' => 1]);

    unlink($this->spoolPath('quarantine/records/'.implode('_', $batch).'.set-aside'));
    ($this->expectPipeline)(null);
});

it('gives both warnings together', function (): void {
    ($this->waitFor)(750);
    $this->setAsideRecords([[1, 'x']]);
    $this->setAsideRecords([[1, 'x']]);

    ($this->expectPipeline)(['behind' => '12 minutes', 'quarantined' => 2]);
});

it('tells a guest nothing', function (): void {
    ($this->waitFor)(750);

    $this->get('/login')->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('pipeline', null));
});

it('still opens the page when the spool cannot be read', function (): void {
    Exceptions::fake();
    File::ensureDirectoryExists($this->spoolPath());
    chmod($this->spoolPath(), 0);

    try {
        ($this->expectPipeline)(null);
    } finally {
        chmod($this->spoolPath(), 0770);
    }

    Exceptions::assertReported(RuntimeException::class);
});
