<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\EnvironmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Str;

final class Environment extends Model
{
    /** @use HasFactory<EnvironmentFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'classification',
        'bg_color',
        'base_url',
        'token',
    ];

    protected $hidden = ['token'];

    public static function generateToken(): string
    {
        return Str::random(52);
    }

    public function dailyEventCounts(): HasMany
    {
        return $this->hasMany(DailyEventCount::class);
    }
}
