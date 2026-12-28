<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class FeeItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'program_name',
        'item',
        'amount',
        'frequency',
        'note',
        'sort_order',
    ];

    /**
     * Pivot fee rows into a breakdown (fee items down, classes across) with a total per class.
     *
     * Returns null unless every row names a fee item, so plain one-amount-per-class fees keep the simple table.
     *
     * @param  Collection<int, FeeItem>  $fees
     * @return array{classes: list<string>, rows: list<array{item: string, amounts: array<string, float>}>, totals: array<string, float>}|null
     */
    public static function breakdown(Collection $fees): ?array
    {
        if ($fees->isEmpty() || $fees->contains(fn (FeeItem $fee): bool => blank($fee->item))) {
            return null;
        }

        $sorted = $fees->sortBy('sort_order')->values();
        $classes = $sorted->pluck('program_name')->unique()->values()->all();

        $rows = $sorted->groupBy('item')->map(fn (Collection $group, string $item): array => [
            'item' => $item,
            'amounts' => $group->pluck('amount', 'program_name')->map(fn ($amount): float => (float) $amount)->all(),
        ])->values()->all();

        $totals = $sorted->groupBy('program_name')
            ->map(fn (Collection $group): float => (float) $group->sum('amount'))
            ->all();

        return ['classes' => $classes, 'rows' => $rows, 'totals' => $totals];
    }
}
