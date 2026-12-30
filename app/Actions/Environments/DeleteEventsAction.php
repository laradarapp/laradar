<?php

declare(strict_types=1);

namespace App\Actions\Environments;

use App\Actions\Ingest\ApplyRetentionAction;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use Illuminate\Support\Facades\Log;

/**
 * Removes the events of deleted environments from ClickHouse, if it can do so quickly. Nobody can open them any more,
 * and what stays behind expires, so a deletion never fails or waits for long because of ClickHouse.
 */
final readonly class DeleteEventsAction
{
    private const int MAX_SECONDS = 5;

    public function __construct(private ClickHouse $clickHouse) {}

    /**
     * @param  list<string>  $uuids
     */
    public function __invoke(array $uuids): void
    {
        if ($uuids === []) {
            return;
        }

        $tables = [...array_keys(ApplyRetentionAction::TABLES), 'ingest_receipts'];
        $stopAt = now()->addSeconds(self::MAX_SECONDS);

        foreach ($tables as $index => $table) {
            $error = now()->greaterThan($stopAt) ? 'It took longer than '.self::MAX_SECONDS.' seconds.' : $this->delete($table, $uuids);

            if ($error !== null) {
                Log::warning('Events of a deleted environment are left to expire.', [
                    'error' => $error,
                    'tables' => array_slice($tables, $index),
                ]);

                return;
            }
        }
    }

    /**
     * @param  list<string>  $uuids
     * @return string|null why it failed
     */
    private function delete(string $table, array $uuids): ?string
    {
        try {
            $this->clickHouse->deleteEnvironments($table, $uuids);

            return null;
        } catch (ClickHouseException $exception) {
            return $exception->getMessage();
        }
    }
}
