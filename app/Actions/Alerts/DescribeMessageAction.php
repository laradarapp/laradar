<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\DTOs\Alerts\AlertMessageDto;
use App\DTOs\Alerts\InstallStateDto;
use App\Enums\AlertTrigger;
use App\Models\AlertFinding;
use App\Models\AlertMessage;
use App\Models\AlertSetting;
use App\Models\Environment;
use App\Services\Mail\MailService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Puts the findings of a message into words. The list of alerts says the same in resources/js/composables/alerts.js.
 */
final readonly class DescribeMessageAction
{
    private const int MOST_LISTED = 10;

    public function __construct(private MailService $mail) {}

    public function __invoke(AlertMessage $message): AlertMessageDto
    {
        $findings = $message->findings()->get()
            ->sortBy([
                fn (AlertFinding $one, AlertFinding $other): int => $this->rank($one) <=> $this->rank($other),
                fn (AlertFinding $one, AlertFinding $other): int => $one->id <=> $other->id,
            ])->values();

        return $message->environment === null ? $this->aboutInstall($findings) : $this->aboutEnvironment($message->environment, $findings);
    }

    /**
     * @param  Collection<int, AlertFinding>  $findings
     */
    private function aboutEnvironment(Environment $environment, Collection $findings): AlertMessageDto
    {
        // A name can hold a line break, and a subject cannot.
        $name = Str::squish("{$environment->name}, {$environment->classification}");
        $summary = $findings->groupBy(fn (AlertFinding $finding): string => $finding->trigger->value)
            ->map(fn (Collection $ofTrigger): string => $this->count($ofTrigger))->join(', ');
        $left = $findings->count() - self::MOST_LISTED;
        // As it is now: the message of an exception may have been stored before somebody switched that off.
        $includesMessages = AlertSetting::query()->find($environment->id)?->includes_messages === true;
        $settings = $this->mail->link('environments.settings', ['environment' => $environment]).'#alerts';

        return new AlertMessageDto(
            subject: "{$name}: {$summary}",
            heading: $name,
            paragraph: 'Laradar found '.$summary.'. Times are in UTC.',
            entries: array_values($findings->take(self::MOST_LISTED)
                ->map(fn (AlertFinding $finding): array => $this->entry($finding, $environment, $includesMessages))->all()),
            more: $left > 0 ? "And {$left} more, which the list shows." : null,
            button: 'Open the alerts',
            link: $this->mail->link('alerts.index', ['environment' => $environment]),
            note: 'You get this because you switched on the alerts of this environment. You can switch them off, and change what '
                ."counts as a problem, at {$settings}",
        );
    }

    /**
     * @param  Collection<int, AlertFinding>  $findings
     */
    private function aboutInstall(Collection $findings): AlertMessageDto
    {
        return new AlertMessageDto(
            subject: 'Laradar itself needs a look',
            heading: 'Laradar itself needs a look',
            paragraph: 'Run php artisan laradar:status on the server for details. Times are in UTC.',
            entries: array_values($findings->map(fn (AlertFinding $finding): array => [
                ...$this->describeFact($finding->subject, $finding->data),
                'time' => 'Since '.$this->time($finding->suspected_at),
                'link' => null,
                'message' => null,
            ])->all()),
            more: null,
            // No page is about the install, and whoever gets this may have no account.
            button: null,
            link: null,
            note: 'You get this because LARADAR_OPERATOR_EMAIL names your address on the server. It ends when that setting is removed.',
        );
    }

    /**
     * @param  Collection<int, AlertFinding>  $findings  of one trigger
     */
    private function count(Collection $findings): string
    {
        $first = $findings->first();
        // One finding can stand for many.
        $number = $findings->sum(fn (AlertFinding $finding): int => $finding->data['number'] ?? 1);

        return match ($first->trigger) {
            AlertTrigger::NewException => $this->numberOf($number, 'new exception'),
            AlertTrigger::FailedJobs => $this->numberOf($findings->sum(fn (AlertFinding $finding): int => $finding->data['count']), 'failed job'),
            AlertTrigger::FailedTask => $this->numberOf($number, 'failed task'),
            AlertTrigger::ServerErrors => "{$findings->last()->data['share']}% 5xx responses",
            AlertTrigger::NoEvents => 'no events for '.$this->numberOf($first->data['hours'], 'hour'),
            AlertTrigger::Install => '',
        };
    }

    /**
     * @return array{label: string, text: string, time: string, link: string, message: string|null}
     */
    private function entry(AlertFinding $finding, Environment $environment, bool $includesMessages): array
    {
        $data = $finding->data;
        $time = $this->time($finding->hour);
        $isMany = isset($data['number']);

        [$label, $text, $page] = match ($finding->trigger) {
            AlertTrigger::NewException => $isMany
                ? [$this->numberOf($data['number'], 'new exception'), $this->names($data), 'environments.exceptions']
                : [$data['label'], $this->join($data['place'], $this->numberOf($data['count'], 'time')), 'environments.exceptions'],
            AlertTrigger::FailedJobs => [$this->numberOf($data['count'], 'failed job'), $this->names($data), 'environments.jobs'],
            AlertTrigger::FailedTask => $isMany
                ? [$this->numberOf($data['number'], 'failed task'), $this->names($data), 'environments.scheduled-tasks']
                : [$data['label'], $this->join($data['place'], 'failed '.$this->numberOf($data['count'], 'time')), 'environments.scheduled-tasks'],
            AlertTrigger::ServerErrors => [
                "{$data['share']}% of requests answered with an error of the server",
                Number::format($data['count']).' of '.Number::format($data['requests']).' requests', 'environments.requests',
            ],
            AlertTrigger::NoEvents, AlertTrigger::Install => [
                'No events for '.$this->numberOf($data['hours'], 'hour'),
                'The last one arrived on '.$this->time(CarbonImmutable::parse($data['last_event_at'])), 'environments.overview',
            ],
        };

        return [
            'label' => $label,
            'text' => $text,
            'time' => $finding->trigger === AlertTrigger::NoEvents ? '' : "In the hour from {$time}",
            'link' => isset($data['group'])
                ? $this->mail->link("{$page}.group", ['environment' => $environment, 'group' => $data['group']])
                : $this->mail->link($page, ['environment' => $environment]),
            'message' => $includesMessages ? $data['message'] ?? null : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{label: string, text: string}
     */
    private function describeFact(string $fact, array $data): array
    {
        $free = fn (): string => Number::fileSize($data['free'], maxPrecision: 1).' are free';

        [$label, $text] = match ($fact) {
            InstallStateDto::BACKLOG => ['Stored events are behind', $this->numberOf($data['count'], 'batch waits', 'batches wait').", the oldest for {$data['age']}"],
            InstallStateDto::QUARANTINE => ['Events are in quarantine', $this->numberOf($data['count'], 'batch', 'batches').' could not be stored'],
            InstallStateDto::DISK => ['The disk of the spool is almost full, so no more events are stored', $free()],
            InstallStateDto::REFUSING => ['The disk of the spool has too little space, so no more events are accepted', $free()],
            InstallStateDto::TABLES => ['ClickHouse lacks tables or views', $data['count'].' missing: '.implode(', ', $data['names'])],
            default => [$fact, ''],
        };

        return ['label' => $label, 'text' => $text];
    }

    /**
     * @param  array<string, mixed>  $data  with the most frequent of many
     */
    private function names(array $data): string
    {
        $names = array_map(fn (array $one): string => "{$one['label']} (".Number::format($one['count']).')', $data['top']);

        return implode(', ', $names).(($data['number'] ?? count($names)) > count($names) ? ' and more' : '');
    }

    /** What an entry is about can have no place. */
    private function join(string ...$parts): string
    {
        return implode(', ', array_filter($parts, fn (string $part): bool => $part !== ''));
    }

    private function numberOf(int $number, string $one, ?string $several = null): string
    {
        return Number::format($number).' '.($number === 1 ? $one : $several ?? "{$one}s");
    }

    private function time(CarbonImmutable $time): string
    {
        return $time->utc()->format('j F Y, H:i');
    }

    private function rank(AlertFinding $finding): int
    {
        return (int) array_search($finding->trigger, AlertTrigger::cases(), true);
    }
}
