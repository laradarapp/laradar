<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\Models\AlertFinding;
use App\Models\Environment;
use Illuminate\Database\Eloquent\Collection;

/**
 * Lists one page of what alerts found in an environment, newest first. What is only suspected is not among it.
 */
final readonly class ListFindingsAction
{
    public const int PER_PAGE = 50;

    /**
     * @return array{rows: Collection<int, AlertFinding>, total: int, page: int} the page is 1 if the one asked for is past the end
     */
    public function __invoke(Environment $environment, int $page): array
    {
        $findings = AlertFinding::query()->where('environment_id', $environment->id)->whereNotNull('confirmed_at');
        $total = (clone $findings)->count();
        $page = ($page - 1) * self::PER_PAGE < $total ? $page : 1;

        return [
            'rows' => $findings->with('message.deliveries')
                ->orderByDesc('confirmed_at')->orderByDesc('id')
                ->forPage($page, self::PER_PAGE)->get(),
            'total' => $total,
            'page' => $page,
        ];
    }
}
