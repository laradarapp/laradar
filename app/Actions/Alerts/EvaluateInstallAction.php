<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\DTOs\Alerts\CandidateDto;
use App\DTOs\Alerts\InstallStateDto;
use App\DTOs\Alerts\VerdictDto;
use App\Enums\AlertTrigger;
use App\Models\AlertFinding;
use Illuminate\Support\Facades\DB;

/**
 * Judges the health of the install, and remembers when it was last behind.
 */
final readonly class EvaluateInstallAction
{
    /** A fact that is gone within this time is not worth a mail. */
    private const int LASTS_SECONDS = 300;

    /** After a longer break of the notifier the whole server may have been off. */
    private const int BREAK_SECONDS = 600;

    public function __construct(
        private CheckInstallAction $check,
        private FindOperatorAction $findOperator,
        private RecordFindingsAction $record,
    ) {}

    public function __invoke(): InstallStateDto
    {
        $state = ($this->check)();

        DB::transaction(function () use ($state): void {
            $notifier = DB::table('alert_notifier')->lockForUpdate()->sole();

            if (! $state->storesEvents() || $notifier->ran_at === null || now()->subSeconds(self::BREAK_SECONDS)->greaterThan($notifier->ran_at)) {
                DB::table('alert_notifier')->update(['behind_at' => now()]);
            }

            ($this->record)(null, $this->judge($state));
        });

        return $state;
    }

    private function judge(InstallStateDto $state): VerdictDto
    {
        $findings = AlertFinding::query()->whereNull('environment_id')->where('trigger', AlertTrigger::Install)->orderBy('id')->get();
        $open = $findings->whereNotNull('confirmed_at')->whereNull('ended_at');

        // Nobody would hear of it.
        if (($this->findOperator)() === null) {
            return new VerdictDto(AlertTrigger::Install, [], array_values($open->modelKeys()));
        }

        $coolDown = now()->subHours(AlertTrigger::Install->coolDownHours());
        $recent = $findings->filter(fn (AlertFinding $finding): bool => $finding->ended_at !== null && $finding->ended_at->greaterThan($coolDown));
        $facts = array_diff_key($state->facts, array_flip($open->pluck('subject')->all()), array_flip($recent->pluck('subject')->all()));
        // A fact keeps the hour in which it was first seen.
        $firstSeen = $findings->whereNull('confirmed_at')->keyBy('subject');

        return new VerdictDto(
            AlertTrigger::Install,
            array_map(fn (string $fact): CandidateDto => CandidateDto::of(
                $fact,
                ($firstSeen->get($fact)->hour ?? now()->startOfHour())->getTimestamp(),
                $facts[$fact],
            ), array_keys($facts)),
            over: array_values($open->filter(
                fn (AlertFinding $finding): bool => ! isset($state->facts[$finding->subject]) && ! in_array($finding->subject, $state->unknown, true),
            )->modelKeys()),
            unknown: $state->unknown,
            lastsSeconds: self::LASTS_SECONDS,
        );
    }
}
