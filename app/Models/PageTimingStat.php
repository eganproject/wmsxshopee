<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

/**
 * Ringkasan waktu respons per route per hari.
 */
class PageTimingStat extends Model
{
    use Prunable;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['day' => 'date'];
    }

    public function prunable(): Builder
    {
        return static::query()->where('day', '<', today()->subDays(config('performance.keep_days') * 2));
    }
}
