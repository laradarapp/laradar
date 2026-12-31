<?php

declare(strict_types=1);

namespace App\Services\ClickHouse\Definitions;

/**
 * Signed-in users, by their requests and exceptions. A guest has no id, and is in neither.
 */
final readonly class UserDefinition extends EventDefinition
{
    /**
     * The latest name and username of each user that are not empty: the beacon sends an empty one when it could not
     * read it. The service adds its condition outside, where it does not reach this query, so the
     * environment is named here as well: another one may have a user of the same id.
     */
    protected const string JOIN = <<<'SQL'

        LEFT JOIN (
            SELECT
                u.environment_uuid AS details_environment,
                u.user_id AS details_id,
                argMaxIf(u.name, u.timestamp, u.name != '') AS details_name,
                argMaxIf(u.username, u.timestamp, u.username != '') AS details_username
            FROM user_details AS u
            WHERE u.environment_uuid = {environment_uuid:UUID}
            GROUP BY u.environment_uuid, u.user_id
        ) AS d ON d.details_environment = r.environment_uuid AND d.details_id = r.labels[1]
        SQL;

    private const string REQUEST = "r.outcome = 'request'";

    /**
     * @return string what the summary calls the user of this id, which the address of the user's page holds too. It repeats
     *                what the projection and the views do
     */
    public static function hashOf(string $id): string
    {
        return md5($id);
    }

    public function source(): string
    {
        return 'user';
    }

    public function projection(): string
    {
        return <<<'SQL'
            SELECT
                environment_uuid,
                'user' AS source,
                lower(hex(MD5(user))) AS group_hash,
                'request' AS outcome,
                toStartOfMinute(timestamp) AS bucket,
                any([user]) AS labels,
                count() AS events,
                sum(duration) AS duration_sum,
                max(duration) AS duration_max,
                max(timestamp) AS last_seen
            FROM request_events
            WHERE user != ''
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            UNION ALL
            SELECT
                environment_uuid,
                'user' AS source,
                lower(hex(MD5(user))) AS group_hash,
                'exception' AS outcome,
                toStartOfMinute(timestamp) AS bucket,
                any([user]) AS labels,
                count() AS events,
                0 AS duration_sum,
                0 AS duration_max,
                max(timestamp) AS last_seen
            FROM exception_events
            WHERE user != ''
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            SQL;
    }

    public function columns(): array
    {
        return [
            // Without a name, the id stands in for it.
            'name' => "if(any(d.details_name) = '', any(r.labels)[1], any(d.details_name))",
            'username' => 'any(d.details_username)',
            'id' => 'any(r.labels)[1]',
            'total' => $this->events(self::REQUEST),
            'exceptions' => $this->events("r.outcome = 'exception'"),
            'last_seen' => 'max(r.last_seen)',
        ];
    }

    public function sorts(): array
    {
        return ['name', 'id', 'total', 'exceptions', 'last_seen'];
    }

    public function defaultSort(): string
    {
        return 'total';
    }

    public function searched(): array
    {
        return ['name', 'username'];
    }

    public function figures(string $when): array
    {
        return [
            'events' => $this->events($when),
            'users' => $this->groups($when),
            'requests' => $this->events(self::REQUEST." AND {$when}"),
        ];
    }

    public function headline(): string
    {
        return 'users';
    }

    public function series(): array
    {
        return ['users' => $this->groups('1')];
    }

    /**
     * @return array<string, string> what the chart of one user stacks, in place of the number of users
     */
    public function seriesOfOne(): array
    {
        return ['requests' => $this->events(self::REQUEST)];
    }
}
