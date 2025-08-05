<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\EventQueryScopes;
use Illuminate\Database\Eloquent\Model;

final class QueryEvent extends Model
{
    use EventQueryScopes;
}
