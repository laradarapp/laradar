<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\EventQueryScopes;
use Illuminate\Database\Eloquent\Model;

final class CacheEvent extends Model
{
    use EventQueryScopes;
}
