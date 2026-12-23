<?php

use App\Models\PokemonTcgSeries;
use App\Models\PokemonTcgSet;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    public ?int $selectedSetId = null;

    public string $cardSearch = '';

    #[On('open-set')]
    public function openSet(int $setId): void
    {
        $this->selectedSetId = $setId;
    }

    #[On('close-set')]
    public function closeSet(): void
    {
        $this->selectedSetId = null;
    }

    public function getStatsProperty(): array
    {
        $userId = auth()->id();

        $uniqueCards = DB::table('pokemon_tcg_user_collections')
            ->where('user_id', $userId)
            ->distinct()
            ->count('card_id');

        $totalQuantity = DB::table('pokemon_tcg_user_collections')
            ->where('user_id', $userId)
            ->sum('quantity');

        $totalCards = DB::table('pokemon_tcg_cards')
            ->join('pokemon_tcg_sets', 'pokemon_tcg_sets.id', '=', 'pokemon_tcg_cards.set_id')
            ->where('pokemon_tcg_sets.is_collection_enabled', true)
            ->count();

        $completeSets = PokemonTcgSet::query()
            ->withCount('cards')
            ->withCount([
                'cards as collection_cards_count' => function ($query) use ($userId) {
                    $query->whereHas('userCollections', function ($collectionQuery) use ($userId) {
                        $collectionQuery->where('user_id', $userId);
                    });
                },
            ])
            ->get()
            ->filter(function ($set) {
                return $set->cards_count > 0
                    && $set->collection_cards_count >= $set->cards_count;
            })
            ->count();

        $rarityOrder = [
            'Common',
            'Uncommon',
            'Rare',
            'Rare Holo',
            'Rare Holo EX',
            'Rare Holo GX',
            'Rare Holo LV.X',
            'Rare Holo Star',
            'Rare Holo V',
            'Rare Holo VMAX',
            'Rare Holo VSTAR',
            'Rare Prime',
            'Rare Prism Star',
            'Rare BREAK',
            'Rare ACE',
            'Rare Shining',
            'Rare Shiny',
            'Rare Shiny GX',
            'Amazing Rare',
            'LEGEND',
            'Double Rare',
            'ACE SPEC Rare',
            'Illustration Rare',
            'Rare Ultra',
            'Ultra Rare',
            'Rare Rainbow',
            'Rare Secret',
            'Special Illustration Rare',
            'Hyper Rare',
            'Mega Hyper Rare',
            'Promo',
        ];

        $rarityCase = 'CASE pokemon_tcg_cards.api_rarity ';
        $rarityBindings = [];

        foreach ($rarityOrder as $index => $rarity) {
            $rarityCase .= 'WHEN ? THEN ? ';
            $rarityBindings[] = $rarity;
            $rarityBindings[] = $index;
        }

        $rarityCase .= 'ELSE ? END';
        $rarityBindings[] = count($rarityOrder);

        $rarities = DB::table('pokemon_tcg_user_collections')
            ->join('pokemon_tcg_cards', 'pokemon_tcg_cards.id', '=', 'pokemon_tcg_user_collections.card_id')
            ->where('pokemon_tcg_user_collections.user_id', $userId)
            ->whereNotNull('pokemon_tcg_cards.api_rarity')
            ->where('pokemon_tcg_cards.api_rarity', '!=', '')
            ->select(
                'pokemon_tcg_cards.api_rarity',
                DB::raw('SUM(pokemon_tcg_user_collections.quantity) as cards_count')
            )
            ->groupBy('pokemon_tcg_cards.api_rarity')
            ->orderByRaw($rarityCase, $rarityBindings)
            ->orderBy('pokemon_tcg_cards.api_rarity')
            ->get();

        return [
            'total_cards' => $totalCards,
            'unique_cards' => $uniqueCards,
            'total_quantity' => $totalQuantity,
            'complete_sets' => $completeSets,
            'progress' => $totalCards > 0
                ? min(100, ($uniqueCards / $totalCards) * 100)
                : 0,
            'rarities' => $rarities,
        ];
    }

    public function getSeriesProperty()
    {
        $userId = auth()->id();

        return PokemonTcgSeries::query()
            ->whereHas('sets', function ($query) {
                $query->where('is_collection_enabled', true);
            })
            ->with([
                'sets' => function ($query) use ($userId) {
                    $query
                        ->where('is_collection_enabled', true)
                        ->with([
                            'logoAsset',
                        ])
                        ->withCount([
                            'cards as collection_cards_count' => function ($cardQuery) use ($userId) {
                                $cardQuery->whereHas('userCollections', function ($collectionQuery) use ($userId) {
                                    $collectionQuery->where('user_id', $userId);
                                });
                            },
                        ])
                        ->selectSub(
                            DB::table('pokemon_tcg_user_collections')
                                ->join('pokemon_tcg_cards', 'pokemon_tcg_cards.id', '=', 'pokemon_tcg_user_collections.card_id')
                                ->whereColumn('pokemon_tcg_cards.set_id', 'pokemon_tcg_sets.id')
                                ->where('pokemon_tcg_user_collections.user_id', $userId)
                                ->selectRaw('COALESCE(SUM(pokemon_tcg_user_collections.quantity), 0)'),
                            'collection_quantity'
                        )
                        ->orderByRaw('api_release_date IS NULL ASC')
                        ->orderBy('api_release_date');
                },
            ])
            ->orderBy(
                PokemonTcgSet::query()
                    ->selectRaw('MIN(api_release_date)')
                    ->whereColumn('pokemon_tcg_sets.series_id', 'pokemon_tcg_series.id')
            )
            ->get();
    }
};
?>

<div>

    <div class="mb-8 grid grid-cols-2 gap-3 lg:grid-cols-4">

        <div class="rounded-lg border border-gray-200 bg-white p-4">

            <p class="text-sm text-gray-500">
                {{ __('general.collection_unique_cards_owned') }}
            </p>

            <p class="mt-2 text-2xl font-bold tabular-nums text-gray-900">
                {{ number_format($this->stats['unique_cards']) }}
            </p>

        </div>

        <div class="rounded-lg border border-gray-200 bg-white p-4">

            <p class="text-sm text-gray-500">
                {{ __('general.collection_total_cards_owned') }}
            </p>

            <p class="mt-2 text-2xl font-bold tabular-nums text-gray-900">
                {{ number_format($this->stats['total_quantity']) }}
            </p>

        </div>

        <div class="rounded-lg border border-gray-200 bg-white p-4">

            <p class="text-sm text-gray-500">
                {{ __('general.collection_complete_sets') }}
            </p>

            <p class="mt-2 text-2xl font-bold tabular-nums text-yellow-600">
                {{ number_format($this->stats['complete_sets']) }}
            </p>

        </div>

        <div class="rounded-lg border border-gray-200 bg-white p-4">

            <div class="flex items-center justify-between gap-2">

                <p class="text-sm text-gray-500">
                    {{ __('general.collection_progress') }}
                </p>

                <span class="text-sm font-semibold tabular-nums text-gray-700">
                    {{ number_format($this->stats['progress'], 1) }}%
                </span>

            </div>

            <p class="mt-2 text-2xl font-bold tabular-nums text-gray-900">
                {{ number_format($this->stats['unique_cards']) }}
                <span class="text-sm font-normal text-gray-400">
                    / {{ number_format($this->stats['total_cards']) }}
                </span>
            </p>

            <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-gray-100">

                <div class="h-full rounded-full bg-[var(--color-primary)] transition-all duration-300"
                     style="width: {{ $this->stats['progress'] }}%">
                </div>

            </div>

        </div>

    </div>

    <div class="mb-8 rounded-lg border border-gray-200 bg-white p-4">

        <div class="mb-4">

            <h2 class="font-semibold text-gray-900">
                {{ __('general.collection_rarities') }}
            </h2>

            <p class="mt-1 text-sm text-gray-500">
                {{ __('general.collection_rarities_description') }}
            </p>

        </div>

        @if ($this->stats['rarities']->isNotEmpty())

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">

                @foreach ($this->stats['rarities'] as $rarity)

                    <div wire:key="collection-rarity-{{ \Illuminate\Support\Str::slug($rarity->api_rarity) }}"
                         class="rounded-md bg-gray-50 p-3">

                        <p class="truncate text-sm font-medium text-gray-700">
                            {{ $rarity->api_rarity }}
                        </p>

                        <p class="mt-2 text-xl font-bold tabular-nums text-gray-900">
                            {{ number_format($rarity->cards_count) }}
                        </p>

                        <p class="text-xs text-gray-500">
                            {{ __('general.collection_rarity_cards') }}
                        </p>

                    </div>

                @endforeach

            </div>

        @else

            <p class="text-sm text-gray-500">
                {{ __('general.collection_no_rarities') }}
            </p>

        @endif

    </div>

    <div class="mb-8">

        <input type="search"
               wire:model.live.debounce.300ms="cardSearch"
               placeholder="{{ __('general.search_collection') }}"
               class="w-full rounded-lg border border-gray-200 bg-white px-4 py-3 text-sm transition-colors duration-200 focus:border-[var(--color-primary)] focus:ring-1 focus:ring-[var(--color-primary)] focus:outline-none"/>

    </div>

    <div
        x-data="{ searching: @entangle('cardSearch').live }"
        x-cloak
    >

        <div x-show="searching.trim() === ''"
             x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="opacity-0 translate-y-2"
             x-transition:enter-end="opacity-100 translate-y-0"
             x-transition:leave="transition ease-in duration-200"
             x-transition:leave-start="opacity-100 translate-y-0"
             x-transition:leave-end="opacity-0 -translate-y-2">

            @foreach ($this->series as $series)

                <div class="mb-8">

                    <h2 class="mb-4 font-semibold text-gray-900">
                        {{ $series->displayName }}
                    </h2>

                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">

                        @foreach ($series->sets as $set)

                            <livewire:collection.collection-set-cards
                                :set-id="$set->id"
                                :set-name="$set->displayName"
                                :set-logo-url="$set->displayLogoUrl"
                                :collection-cards-count="$set->collection_cards_count"
                                :collection-quantity="$set->collection_quantity"
                                :total-card-count="$set->api_card_count_total"
                                :key="'collection-set-'.$set->id"
                            />

                        @endforeach

                    </div>

                </div>

            @endforeach

        </div>

        <div x-show="searching.trim() !== ''"
             x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="opacity-0 translate-y-2"
             x-transition:enter-end="opacity-100 translate-y-0"
             x-transition:leave="transition ease-in duration-200"
             x-transition:leave-start="opacity-100 translate-y-0"
             x-transition:leave-end="opacity-0 -translate-y-2">

            @if (mb_strlen(trim($cardSearch)) < 2)

                <p class="text-sm text-gray-500">
                    {{ __('general.collection_search_minimum') }}
                </p>

            @else

                <livewire:collection.collection-card-search
                    :search="$cardSearch"
                    :key="'collection-card-search'"
                />

            @endif

        </div>

    </div>

    <div x-data="{ open: @entangle('selectedSetId') }"
         @keydown.escape.window="$wire.closeSet()">

        <template x-teleport="body">

            <div x-show="open !== null"
                 x-cloak
                 class="fixed inset-0 z-[99999] flex justify-end">

                <button type="button"
                        wire:click="closeSet"
                        class="absolute inset-0 bg-transparent"
                        aria-label="Close">
                </button>

                <div x-show="open !== null"
                     x-transition:enter="transition ease-out duration-300"
                     x-transition:enter-start="translate-x-full"
                     x-transition:enter-end="translate-x-0"
                     x-transition:leave="transition ease-in duration-200"
                     x-transition:leave-start="translate-x-0"
                     x-transition:leave-end="translate-x-full"
                     class="relative z-10 flex h-full w-full flex-col overflow-y-auto bg-white shadow-xl">

                    <div class="mx-auto min-h-full w-full max-w-[1600px]">

                        @if ($selectedSetId)

                            <livewire:collection.collection-set-detail
                                :set-id="$selectedSetId"
                                :key="'collection-set-detail-'.$selectedSetId"
                            />

                        @endif

                    </div>

                </div>

            </div>

        </template>

    </div>

</div>