<?php

declare(strict_types=1);

namespace App\DTOs\Alerts;

use App\Enums\AlertTrigger;

/**
 * What one look says about one trigger. Only for a look that succeeded: a failed one says nothing, not even that nothing was
 * found.
 */
final readonly class VerdictDto
{
    /**
     * @param  list<CandidateDto>  $candidates  what is to be suspected, or confirmed if it is suspected already. A suspicion
     *                                          that is not among them was wrong
     * @param  list<int>  $over  the ids of findings whose state has ended
     * @param  list<string>  $unknown  subjects about which nothing could be found out, so that nothing changes for them
     * @param  int  $lastsSeconds  how long a suspicion has to last until it is confirmed
     */
    public function __construct(
        public AlertTrigger $trigger,
        public array $candidates,
        public array $over = [],
        public array $unknown = [],
        public int $lastsSeconds = 0,
    ) {}
}
