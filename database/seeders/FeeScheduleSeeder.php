<?php

namespace Database\Seeders;

use App\Models\FeeItem;
use Illuminate\Database\Seeder;

class FeeScheduleSeeder extends Seeder
{
    /**
     * Classes, in the order they appear as columns on the Admissions page.
     *
     * @var list<string>
     */
    public const CLASSES = ['Preparatory', 'Nursery', 'Primary 1-4', 'Primary 5'];

    /**
     * Fee items in display order. A missing class means the item does not apply to it.
     *
     * @var array<string, array<string, int>>
     */
    public const SCHEDULE = [
        'Tuition' => ['Preparatory' => 80000, 'Nursery' => 80000, 'Primary 1-4' => 80000, 'Primary 5' => 80000],
        'Books' => ['Preparatory' => 7500, 'Nursery' => 7500, 'Primary 1-4' => 7500, 'Primary 5' => 7500],
        'Medical' => ['Preparatory' => 2500, 'Nursery' => 2500, 'Primary 1-4' => 2500, 'Primary 5' => 2500],
        'Security' => ['Preparatory' => 3500, 'Nursery' => 3500, 'Primary 1-4' => 3500, 'Primary 5' => 3500],
        'Club' => ['Primary 1-4' => 5000],
        'Online portal' => ['Preparatory' => 2000, 'Nursery' => 2000, 'Primary 1-4' => 2000, 'Primary 5' => 2000],
        'Toiletries' => ['Preparatory' => 1500, 'Nursery' => 1500, 'Primary 1-4' => 1500, 'Primary 5' => 1500],
        'Lesson (compulsory)' => ['Primary 5' => 15000],
        'After-school care' => ['Preparatory' => 15000],
    ];

    /**
     * Replace the published fees with the full per-class schedule.
     */
    public function run(): void
    {
        FeeItem::query()->delete();

        $itemPosition = 0;

        foreach (self::SCHEDULE as $item => $amounts) {
            foreach (self::CLASSES as $classPosition => $class) {
                if (isset($amounts[$class])) {
                    FeeItem::create([
                        'program_name' => $class,
                        'item' => $item,
                        'amount' => $amounts[$class],
                        'frequency' => 'Termly',
                        'sort_order' => $itemPosition * 10 + $classPosition,
                    ]);
                }
            }

            $itemPosition++;
        }
    }
}
