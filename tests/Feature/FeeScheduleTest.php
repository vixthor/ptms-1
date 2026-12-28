<?php

namespace Tests\Feature;

use App\Models\FeeItem;
use Database\Seeders\FeeScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeeScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_schedule_totals_match_the_published_fee_sheet(): void
    {
        $this->seed(FeeScheduleSeeder::class);

        $breakdown = FeeItem::breakdown(FeeItem::orderBy('sort_order')->get());

        $this->assertSame(['Preparatory', 'Nursery', 'Primary 1-4', 'Primary 5'], $breakdown['classes']);
        $this->assertSame(
            ['Preparatory' => 112000.0, 'Nursery' => 97000.0, 'Primary 1-4' => 102000.0, 'Primary 5' => 112000.0],
            $breakdown['totals'],
        );
        $this->assertSame('Tuition', $breakdown['rows'][0]['item']);
        $this->assertSame('After-school care', end($breakdown['rows'])['item']);
    }

    public function test_admissions_page_shows_the_breakdown_with_totals(): void
    {
        $this->seed(FeeScheduleSeeder::class);

        $response = $this->get(route('public.admissions'));

        $response->assertOk();
        $response->assertSeeInOrder(['Fee item', 'Preparatory', 'Nursery', 'Primary 1-4', 'Primary 5'], false);
        $response->assertSee('₦80,000', false);
        $response->assertSee('₦112,000', false);
        $response->assertSee('₦97,000', false);
        $response->assertSee('₦102,000', false);
    }

    public function test_fees_without_an_item_keep_the_simple_table(): void
    {
        FeeItem::factory()->create(['program_name' => 'Creche', 'item' => null, 'amount' => 120]);

        $response = $this->get(route('public.admissions'));

        $response->assertOk();
        $response->assertSee('Frequency');
        $response->assertDontSee('Fee item');
    }
}
