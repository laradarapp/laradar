<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\IsEventModel;
use Illuminate\Database\Eloquent\Model;

final class QueuedJobEvent extends Model
{
    use IsEventModel;
}
