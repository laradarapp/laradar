<?php

declare(strict_types=1);

use App\Actions\Alerts\DescribeMessageAction;
use App\DTOs\Alerts\AlertMessageDto;
use App\DTOs\Alerts\InstallStateDto;
use App\Enums\AlertTrigger;
use App\Models\AlertFinding;
use App\Models\AlertMessage;
use App\Models\AlertSetting;
use App\Models\Environment;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    config(['app.url' => 'https://laradar.example/']);
    $this->environment = Environment::factory()->create(['name' => "Shop\r\nBcc: x", 'classification' => 'Production']);
    $this->url = "https://laradar.example/environments/{$this->environment->uuid}";
    $this->hour = CarbonImmutable::parse('2027-01-02 14:00:00');
    $this->message = AlertMessage::factory()->create(['environment_id' => $this->environment->id]);
    $this->find = fn (AlertTrigger $trigger, array $data, array $changes = []): AlertFinding => AlertFinding::factory()->settled($this->message)->create([
        'environment_id' => $this->message->environment_id, 'trigger' => $trigger, 'data' => $data, 'hour' => $this->hour, ...$changes,
    ]);
    $this->describe = fn (): AlertMessageDto => app(DescribeMessageAction::class)($this->message);
});

it('names and counts in the subject, and never quotes an event there', function (): void {
    ($this->find)(AlertTrigger::NoEvents, ['hours' => 24, 'last_event_at' => '2027-01-01T14:10:00Z']);
    ($this->find)(AlertTrigger::FailedTask, ['label' => "prune\r\nevil", 'place' => '0 * * * *', 'count' => 1, 'group' => 'tt']);
    ($this->find)(AlertTrigger::NewException, ['label' => 'Fault', 'place' => '', 'count' => 1, 'group' => 'aa']);
    ($this->find)(AlertTrigger::NewException, ['number' => 1200, 'top' => [['label' => 'One', 'place' => 'a:1', 'count' => 2000]]]);
    ($this->find)(AlertTrigger::FailedJobs, ['count' => 12, 'top' => [['label' => 'Import', 'count' => 12]]]);
    ($this->find)(AlertTrigger::ServerErrors, ['count' => 11, 'requests' => 2000, 'share' => 5.5]);

    $mail = ($this->describe)();

    expect($mail->subject)->toBe(
        'Shop Bcc: x, Production: 1,201 new exceptions, 12 failed jobs, 1 failed task, 5.5% 5xx responses, no events for 24 hours',
    )->and($mail->link)->toBe("{$this->url}/alerts")
        ->and($mail->note)->toContain("{$this->url}/settings#alerts")
        ->and($mail->more)->toBeNull()
        ->and(array_map(array_values(...), $mail->entries))->toBe([
            ['Fault', '1 time', 'In the hour from 2 January 2027, 14:00', "{$this->url}/exceptions/aa", null],
            ['1,200 new exceptions', 'One (2,000) and more', 'In the hour from 2 January 2027, 14:00', "{$this->url}/exceptions", null],
            ['12 failed jobs', 'Import (12)', 'In the hour from 2 January 2027, 14:00', "{$this->url}/jobs", null],
            ["prune\r\nevil", '0 * * * *, failed 1 time', 'In the hour from 2 January 2027, 14:00', "{$this->url}/scheduled-tasks/tt", null],
            [
                '5.5% of requests answered with an error of the server', '11 of 2,000 requests', 'In the hour from 2 January 2027, 14:00',
                "{$this->url}/requests", null,
            ],
            ['No events for 24 hours', 'The last one arrived on 1 January 2027, 14:10', '', "{$this->url}/overview", null],
        ]);
});

it('lists ten, and says how many it leaves out', function (): void {
    AlertSetting::factory()->create(['environment_id' => $this->environment->id, 'includes_messages' => true]);

    foreach (range(1, 13) as $number) {
        ($this->find)(AlertTrigger::NewException, ['label' => "Fault {$number}", 'place' => 'a:1', 'count' => 1, 'group' => 'aa', 'message' => 'of 7']);
    }

    $mail = ($this->describe)();

    expect($mail->entries)->toHaveCount(10)
        ->and($mail->entries[9])->toMatchArray(['label' => 'Fault 10', 'message' => 'of 7'])
        ->and($mail->more)->toBe('And 3 more, which the list shows.')
        ->and($mail->subject)->toEndWith(': 13 new exceptions');
});

it('leaves out the message of an exception that was stored before that was switched off', function (bool $hasSetting): void {
    ($this->find)(AlertTrigger::NewException, ['label' => 'Fault', 'place' => 'a:1', 'count' => 1, 'group' => 'aa', 'message' => 'of customer 7']);

    if ($hasSetting) {
        $setting = AlertSetting::factory()->create(['environment_id' => $this->environment->id, 'includes_messages' => true]);
        expect(($this->describe)()->entries[0]['message'])->toBe('of customer 7');
        $setting->update(['includes_messages' => false]);
    }

    expect(json_encode(($this->describe)()))->toContain('Fault')->not->toContain('customer 7');
})->with(['switched off' => [true], 'never chosen' => [false]]);

it('tells the operator what is wrong, and how to end it', function (): void {
    $this->message = AlertMessage::factory()->create(['environment_id' => null]);

    foreach ([
        [InstallStateDto::BACKLOG, ['count' => 1, 'age' => '12 minutes']], [InstallStateDto::QUARANTINE, ['count' => 2]],
        [InstallStateDto::DISK, ['free' => 104_857_600]], [InstallStateDto::REFUSING, ['free' => 104_857_600]],
        [InstallStateDto::TABLES, ['count' => 1, 'names' => ['query_events']]],
    ] as [$fact, $data]) {
        ($this->find)(AlertTrigger::Install, $data, ['subject' => $fact]);
    }

    $mail = ($this->describe)();

    expect(array_column($mail->entries, 'text'))->toBe([
        '1 batch waits, the oldest for 12 minutes', '2 batches could not be stored', '100 MB are free', '100 MB are free', '1 missing: query_events',
    ])->and(array_column($mail->entries, 'label'))->not->toContain('')
        ->and($mail->link)->toBeNull()->and($mail->button)->toBeNull()
        ->and($mail->note)->toContain('LARADAR_OPERATOR_EMAIL');
});
