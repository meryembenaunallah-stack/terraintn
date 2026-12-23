<?php

namespace Tests\Feature;

use App\Models\Court;
use Database\Seeders\TerrainTnSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class CourtPriceFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_price_filter_and_sort_use_the_price_of_a_slot(): void
    {
        $this->seed(TerrainTnSeeder::class);

        $courts = $this->getJson('/api/v1/courts?min_price=50&max_price=90&sort=price&direction=asc')
            ->assertOk()
            ->json('data');

        $prices = array_map(fn (array $court) => $court['price_per_hour'] * $court['slot_duration'] / 60, $courts);
        $sorted = $prices;
        sort($sorted);

        $this->assertNotEmpty($prices);
        $this->assertGreaterThanOrEqual(50, min($prices));
        $this->assertLessThanOrEqual(90, max($prices));
        $this->assertSame($sorted, $prices);
    }

    public function test_web_price_range_20_to_180_returns_all_published_active_courts(): void
    {
        $this->seed(TerrainTnSeeder::class);

        $courts = Court::query()
            ->where('is_active', true)
            ->whereHas('club', fn ($clubs) => $clubs->where('status', 'published')->whereNull('clubs.deleted_at'))
            ->with('club')
            ->get();

        $courts[0]->update(['is_active' => false]);
        $draftCourt = $courts->first(fn (Court $court) => $court->club_id !== $courts[0]->club_id);
        $draftCourt->club->update(['status' => 'draft']);

        $expectedIds = Court::query()
            ->where('is_active', true)
            ->whereHas('club', fn ($clubs) => $clubs->where('status', 'published')->whereNull('clubs.deleted_at'))
            ->pluck('id')
            ->sort()
            ->values()
            ->all();
        $returnedIds = $this->fetchWebCourts([
            'price_min' => 20,
            'price_max' => 180,
        ])->pluck('id')->sort()->values()->all();

        $this->assertNotEmpty($expectedIds);
        $this->assertSame($expectedIds, $returnedIds);
    }

    public function test_web_price_range_50_to_90_returns_only_matching_slot_prices(): void
    {
        $this->seed(TerrainTnSeeder::class);

        $courts = $this->fetchWebCourts([
            'price_min' => 50,
            'price_max' => 90,
        ]);

        $this->assertNotEmpty($courts);
        foreach ($courts as $court) {
            $slotPrice = (float) $court->price_per_hour * ((int) $court->slot_duration / 60);
            $this->assertGreaterThanOrEqual(50, $slotPrice);
            $this->assertLessThanOrEqual(90, $slotPrice);
        }
    }

    private function fetchWebCourts(array $filters): Collection
    {
        $courts = collect();
        $page = 1;
        $lastPage = 1;

        do {
            $response = $this->get(route('courts.index', [...$filters, 'page' => $page]))
                ->assertOk();
            $paginator = $response->viewData('courts');
            $courts = $courts->concat($paginator->getCollection());
            $lastPage = $paginator->lastPage();
            $page++;
        } while ($page <= $lastPage);

        return $courts;
    }
}
