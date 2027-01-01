<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ReferenceNumberGenerator
{
    public static function next(Model $model, string $prefix, string $column = 'reference_number'): string
    {
        return DB::transaction(function () use ($model, $prefix, $column) {
            $year = now()->year;
            DB::table('reference_sequences')->insertOrIgnore([
                'prefix' => $prefix,
                'year' => $year,
                'value' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = DB::table('reference_sequences')
                ->where('prefix', $prefix)
                ->where('year', $year)
                ->lockForUpdate()
                ->first();

            $latest = $model->newQuery()
                ->where($column, 'like', $prefix.'-'.$year.'-%')
                ->orderByDesc('id')
                ->value($column);
            $existingValue = $latest && preg_match('/-(\d+)$/', $latest, $matches)
                ? (int) $matches[1]
                : 0;
            $next = max((int) $sequence->value, $existingValue) + 1;

            DB::table('reference_sequences')
                ->where('id', $sequence->id)
                ->update(['value' => $next, 'updated_at' => now()]);

            return sprintf('%s-%d-%04d', $prefix, $year, $next);
        });
    }
}
