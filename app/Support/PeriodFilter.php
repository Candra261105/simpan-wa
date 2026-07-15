<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class PeriodFilter
{
    public static function fromRequest(Request $request): array
    {
        $year = (int) $request->input('year', now()->year);
        $month = $request->filled('month') ? (int) $request->input('month') : null;

        return [
            'year'  => $year,
            'month' => $month,
        ];
    }

    public static function apply(Builder $query, int $year, ?int $month, string $column = 'timestamp'): Builder
    {
        return $query
            ->whereYear($column, $year)
            ->when($month, fn (Builder $q) => $q->whereMonth($column, $month));
    }
}
