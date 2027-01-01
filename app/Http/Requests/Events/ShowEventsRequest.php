<?php

declare(strict_types=1);

namespace App\Http\Requests\Events;

use App\DTOs\Events\EventPageQueryDto;
use App\DTOs\Events\OpenExceptionDto;
use App\DTOs\Events\OpenLineDto;
use App\DTOs\Events\TableQueryDto;
use App\DTOs\Events\WindowDto;
use App\Enums\Period;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\Definitions\HasGroupPage;
use App\Services\ClickHouse\Definitions\LogDefinition;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The query string of an event page. These addresses are shared and kept, so a value that cannot be used becomes the
 * default and is never an error.
 */
final class ShowEventsRequest extends FormRequest
{
    private const int LONGEST_SEARCH = 200;

    private const int LAST_PAGE = 1_000_000;

    public function authorize(): bool
    {
        return $this->user()->can('view', $this->route('environment'));
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * The page of an execution has only this and an open line.
     */
    public function period(): Period
    {
        return Period::fromQuery($this->text('period'), $this->retentionDays());
    }

    /**
     * The time that it covers.
     */
    public function window(): WindowDto
    {
        return $this->period()->window($this->retentionDays());
    }

    public function toDto(EventDefinition $definition): EventPageQueryDto
    {
        return $this->pageQuery(
            $definition->sorts(),
            $definition->defaultSort(),
            search: mb_substr($this->text('search'), 0, self::LONGEST_SEARCH),
            group: $definition instanceof LogDefinition ? null : $this->openRow(),
            level: $definition instanceof LogDefinition ? $this->level() : null,
        );
    }

    /**
     * What the page of one group shows: its events, the newest first unless the address says otherwise.
     *
     * @param  string  $group  its hash
     */
    public function toGroupDto(EventDefinition&HasGroupPage $definition, string $group): EventPageQueryDto
    {
        $sorts = array_values(array_intersect(HasGroupPage::EVENT_SORTS, array_keys($definition->eventColumns())));

        return $this->pageQuery($sorts, 'time', group: $group);
    }

    /**
     * What the page of one user shows: one of their two lists, the newest first.
     *
     * @param  string  $group  the hash of the user's id
     */
    public function toUserDto(string $group): EventPageQueryDto
    {
        return $this->pageQuery([], 'time', group: $group);
    }

    /**
     * Which of the two that is.
     *
     * @return string `requests` or `exceptions`
     */
    public function userList(): string
    {
        return $this->text('list') === 'exceptions' ? 'exceptions' : 'requests';
    }

    /**
     * The exception whose stack trace is open, on the page of its group or of its execution.
     *
     * @param  string  $pattern  of what names it there beside its time
     */
    public function openException(string $pattern): ?OpenExceptionDto
    {
        return OpenExceptionDto::from($this->text('open'), $pattern);
    }

    /**
     * The log line, query or outgoing request that is open on the page of its execution.
     */
    public function openLine(): ?OpenLineDto
    {
        return OpenLineDto::from($this->text('open'));
    }

    /**
     * @param  list<string>  $sorts
     */
    private function pageQuery(
        array $sorts,
        string $defaultSort,
        string $search = '',
        ?string $group = null,
        ?string $level = null,
    ): EventPageQueryDto {
        $retentionDays = $this->retentionDays();
        $period = $this->period();
        $sort = $this->text('sort');
        $isKnown = in_array($sort, $sorts, true);

        return new EventPageQueryDto(
            period: $period,
            periods: Period::offered($retentionDays),
            table: new TableQueryDto(
                window: $period->window($retentionDays),
                search: $search,
                sort: $isKnown ? $sort : $defaultSort,
                descending: ! $isKnown || $this->text('direction') !== 'asc',
                page: $this->pageNumber(),
                level: $level,
            ),
            group: $group,
        );
    }

    private function pageNumber(): int
    {
        return filter_var($this->text('page'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => self::LAST_PAGE, 'default' => 1],
        ]);
    }

    /**
     * @return string|null the hash of the group whose row is open
     */
    private function openRow(): ?string
    {
        $group = $this->text('open');

        return preg_match('/^[0-9a-f]{32}$/D', $group) === 1 ? $group : null;
    }

    /**
     * @return string|null the only level to list, or null for all of them
     */
    private function level(): ?string
    {
        $level = $this->text('level');

        return in_array($level, LogDefinition::LEVELS, true) ? $level : null;
    }

    private function retentionDays(): int
    {
        // AppServiceProvider has refused anything but a whole number.
        return (int) config('laradar.retention_days');
    }

    /**
     * A parameter may also be missing, a list, or bytes that are no text and could not be sent back as JSON.
     */
    private function text(string $parameter): string
    {
        $value = $this->query($parameter);

        return is_string($value) && mb_check_encoding($value, 'UTF-8') ? $value : '';
    }
}
