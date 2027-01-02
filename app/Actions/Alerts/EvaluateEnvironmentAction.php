<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\Actions\Environments\FindFirstEventAction;
use App\Actions\Environments\FindLastEventAction;
use App\DTOs\Alerts\CandidateDto;
use App\DTOs\Alerts\KnownSubjectsDto;
use App\DTOs\Alerts\RuleDto;
use App\DTOs\Alerts\VerdictDto;
use App\Enums\AlertTrigger;
use App\Models\AlertFinding;
use App\Models\AlertSetting;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\EventScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Judges one environment by clock hours that lie behind, and not by what is new since the last round. So events that arrive
 * late and a notifier that was away need no memory: the same hours are read again, and what is stored already is left out.
 *
 * Without a signed-in user a scope is built here and nowhere else, from the environment whose turn it is, which the notifier
 * has just read from PostgreSQL.
 */
final readonly class EvaluateEnvironmentAction
{
    /** How far back failures are looked for, which is as much of a break as is caught up with. */
    private const int HOURS = 24;

    private const int DAYS_OF_NEW_EXCEPTIONS = 7;

    /** In the first hours of an environment every exception is new. */
    private const int LEARNING_HOURS = 24;

    /** What waited while the install was behind has to arrive first. */
    private const int QUIET_HOURS_AFTER_BEHIND = 1;

    /**
     * @param  int  $days  the checked retention, from AppServiceProvider
     */
    public function __construct(
        private LockAlertsAction $lock,
        private FindRulesAction $findRules,
        private FindNewExceptionsAction $findNewExceptions,
        private FindFailedJobsAction $findFailedJobs,
        private FindFailedTasksAction $findFailedTasks,
        private FindServerErrorsAction $findServerErrors,
        private FindLastEventAction $findLastEvent,
        private FindFirstEventAction $findFirstEvent,
        private RecordFindingsAction $record,
        private int $days,
    ) {}

    /**
     * @return bool false when ClickHouse failed. Then nothing was found, and nothing ended
     */
    public function __invoke(Environment $environment): bool
    {
        $setting = DB::transaction(fn (): ?AlertSetting => ($this->lock)($environment->id));

        if ($setting === null) {
            return true;
        }

        $rules = ($this->findRules)($environment->id, $setting->created_at);

        try {
            $scope = EventScope::forEnvironment($environment);
            $setting->new_since ??= $rules[AlertTrigger::NewException->value]->isOn ? $this->newSince($scope, $setting) : null;
            $verdicts = array_map(fn (RuleDto $rule): VerdictDto => $this->judge($scope, $rule, $setting), array_values($rules));
        } catch (ClickHouseException $exception) {
            // Its turn is over all the same, or it would always be the first.
            AlertSetting::query()->whereKey($environment->id)->update(['evaluated_at' => now()]);
            Log::warning('An environment could not be judged. It is tried again in the next round.', [
                'environment' => $environment->uuid, 'code' => $exception->getCode(), 'error' => $exception->errorName,
            ]);

            return false;
        }

        DB::transaction(function () use ($environment, $setting, $rules, $verdicts): void {
            $current = ($this->lock)($environment->id);

            if ($current === null) {
                return;
            }

            $current->evaluated_at = CarbonImmutable::now();

            // Somebody changed them meanwhile, so this was judged by what does not hold any more.
            if (json_encode(($this->findRules)($environment->id, $current->created_at)) === json_encode($rules)) {
                $current->new_since ??= $setting->new_since;
                ($this->record)($environment->id, ...$verdicts);
            }

            $current->save();
        });

        return true;
    }

    private function judge(EventScope $scope, RuleDto $rule, AlertSetting $setting): VerdictDto
    {
        $findings = fn () => AlertFinding::query()
            ->where('environment_id', $setting->environment_id)
            ->where('trigger', $rule->trigger)
            ->whereNotNull('confirmed_at');

        // What is off is not asked about, and what it found before is over without a word.
        if (! $rule->isOn) {
            return new VerdictDto($rule->trigger, [], $rule->trigger->isState() ? $findings()->whereNull('ended_at')->pluck('id')->all() : []);
        }

        $hours = CarbonImmutable::now()->startOfHour()->subHours(self::HOURS);

        return match ($rule->trigger) {
            AlertTrigger::NewException => $this->judgeExceptions($scope, $rule, $setting, $findings()),
            AlertTrigger::FailedJobs => $this->judgeJobs($scope, $rule, $hours, $findings()),
            AlertTrigger::FailedTask => $this->judgeTasks($scope, $rule, $hours, $findings()),
            AlertTrigger::ServerErrors => $this->judgeRequests($scope, $rule, $hours, $findings()),
            AlertTrigger::NoEvents => $this->judgeSilence($scope, $rule, $findings()),
            AlertTrigger::Install => new VerdictDto($rule->trigger, []),
        };
    }

    /**
     * @param  Builder<AlertFinding>  $confirmed
     */
    private function judgeExceptions(EventScope $scope, RuleDto $rule, AlertSetting $setting, Builder $confirmed): VerdictDto
    {
        // Nothing has arrived yet.
        if ($setting->new_since === null) {
            return new VerdictDto($rule->trigger, []);
        }

        $flood = (clone $confirmed)->where('subject', AlertFinding::TOO_MANY)->latest('covers_until')->first();
        $now = CarbonImmutable::now('UTC');
        $from = max(
            $setting->new_since,
            $rule->firstHour(),
            $now->startOfHour()->subDays(self::DAYS_OF_NEW_EXCEPTIONS),
            // Of the day before this one all is still stored, so what occurs every day is seen to have occurred before.
            $now->startOfDay()->subDays($this->days - 1),
            $flood === null ? $setting->new_since : RuleDto::nextHour($flood->covers_until),
        );

        if ($from->greaterThan($now)) {
            return new VerdictDto($rule->trigger, []);
        }

        $known = $confirmed->where('hour', '>=', $from)->orderByDesc('hour')->orderByDesc('id')->pluck('subject')->all();

        return new VerdictDto($rule->trigger, ($this->findNewExceptions)(
            $scope, $rule->threshold, new KnownSubjectsDto($from->getTimestamp(), array_fill_keys($known, PHP_INT_MAX)), $setting->includes_messages,
        ));
    }

    /**
     * @param  Builder<AlertFinding>  $confirmed
     */
    private function judgeJobs(EventScope $scope, RuleDto $rule, CarbonImmutable $hours, Builder $confirmed): VerdictDto
    {
        $last = $confirmed->latest('covers_until')->first();
        $from = max($hours, $rule->firstHour(), $last === null ? $hours : $this->countsAgain($last));
        $candidate = $from->isFuture() ? null : ($this->findFailedJobs)($scope, $rule->threshold, $from->getTimestamp());

        return new VerdictDto($rule->trigger, $candidate === null ? [] : [$candidate]);
    }

    /**
     * @param  Builder<AlertFinding>  $confirmed
     */
    private function judgeTasks(EventScope $scope, RuleDto $rule, CarbonImmutable $hours, Builder $confirmed): VerdictDto
    {
        $until = [];
        $from = max($hours, $rule->firstHour());

        foreach ($confirmed->where('covers_until', '>=', $hours->subHours($rule->trigger->coolDownHours()))->orderByDesc('covers_until')->orderByDesc('id')->get() as $finding) {
            if ($finding->subject === AlertFinding::TOO_MANY) {
                $from = max($from, $this->countsAgain($finding));
            } else {
                $until[$finding->subject] ??= $this->countsAgain($finding)->getTimestamp();
            }
        }

        return new VerdictDto($rule->trigger, $from->isFuture()
            ? []
            : ($this->findFailedTasks)($scope, $rule->threshold, new KnownSubjectsDto($from->getTimestamp(), $until)));
    }

    /**
     * @param  Builder<AlertFinding>  $confirmed
     */
    private function judgeRequests(EventScope $scope, RuleDto $rule, CarbonImmutable $hours, Builder $confirmed): VerdictDto
    {
        $read = ($this->findServerErrors)($scope, $hours->getTimestamp());
        $isBad = fn (array $hour): bool => $rule->threshold * $hour['requests'] <= $hour['errors'] * 100;
        $open = (clone $confirmed)->whereNull('ended_at')->first();

        if ($open !== null) {
            $newest = $read[0] ?? null;
            // Without an hour that can be judged in all this time, nobody can say that it goes on.
            $isOver = $newest === null || ($newest['hour'] > $open->hour->getTimestamp() && ! $isBad($newest));

            return new VerdictDto($rule->trigger, [], $isOver ? [$open->id] : []);
        }

        $ended = $confirmed->latest('ended_at')->first()?->ended_at;

        if ($ended !== null && $ended->addHours($rule->trigger->coolDownHours())->isFuture()) {
            return new VerdictDto($rule->trigger, []);
        }

        $from = max($rule->firstHour(), $ended === null ? $hours : RuleDto::nextHour($ended))->getTimestamp();
        $bad = array_find($read, fn (array $hour): bool => $hour['hour'] >= $from && $isBad($hour));

        return new VerdictDto($rule->trigger, $bad === null ? [] : [CandidateDto::of('', $bad['hour'], [
            'count' => $bad['errors'],
            'requests' => $bad['requests'],
            'share' => round($bad['errors'] * 100 / $bad['requests'], 1),
        ])]);
    }

    /**
     * @param  Builder<AlertFinding>  $confirmed
     */
    private function judgeSilence(EventScope $scope, RuleDto $rule, Builder $confirmed): VerdictDto
    {
        $last = ($this->findLastEvent)($scope);
        $last = $last === null ? null : CarbonImmutable::parse($last);
        $open = $confirmed->whereNull('ended_at')->first();

        if ($open !== null) {
            $isOver = $last !== null && $last->greaterThan($open->data['last_event_at']);

            return new VerdictDto($rule->trigger, [], $isOver ? [$open->id] : []);
        }

        // An environment that never sent anything is not silent, but not connected yet.
        if ($last === null || $this->wasBehind()) {
            return new VerdictDto($rule->trigger, []);
        }

        // To the second, and not by the hour: what was silent before anybody watched is no news. But a threshold that was
        // lowered since then has to find a silence that goes on.
        $crossing = max($last->addHours($rule->threshold), $rule->changedAt ?? $last);

        return new VerdictDto($rule->trigger, $crossing->isFuture() || $crossing->lessThan($rule->watchedSince) ? [] : [
            CandidateDto::of('', $crossing->startOfHour()->getTimestamp(), [
                'last_event_at' => $last->toJSON(), 'hours' => $rule->threshold,
            ]),
        ]);
    }

    /**
     * Whether events may be missing because of this install: then every environment looks silent.
     */
    private function wasBehind(): bool
    {
        return DB::table('alert_notifier')->where('behind_at', '>', now()->subHours(self::QUIET_HOURS_AFTER_BEHIND))->exists();
    }

    /**
     * @return CarbonImmutable the first hour in which the subject of a finding counts again
     */
    private function countsAgain(AlertFinding $finding): CarbonImmutable
    {
        return $finding->covers_until->addHours(1 + $finding->trigger->coolDownHours());
    }

    /**
     * @return CarbonImmutable|null the first full hour in which an exception can be new, or null while nothing has arrived
     */
    private function newSince(EventScope $scope, AlertSetting $setting): ?CarbonImmutable
    {
        $first = ($this->findFirstEvent)($scope);

        return $first === null ? null : RuleDto::nextHour($setting->created_at->max($first->addHours(self::LEARNING_HOURS)));
    }
}
