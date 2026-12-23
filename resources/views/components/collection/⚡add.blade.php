<?php

use App\Models\PokemonTcgCard;
use App\Models\PokemonTcgSet;
use App\Models\PokemonTcgUserCollection;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $search = '';

    /**
     * Reset pagination when the search changes.
     */
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function clearSearch(): void
    {
        $this->search = '';
        $this->resetPage();
    }

    /**
     * Get matching Pokémon TCG cards.
     */
    public function getCardsProperty()
    {
        $search = trim($this->search);

        if (mb_strlen($search) < 2) {
            return PokemonTcgCard::query()
                ->whereRaw('1 = 0')
                ->paginate(25);
        }

        $setSearchMatches = PokemonTcgSet::query()
            ->where('pokemon_tcg_sets.api_name', 'like', "%{$search}%")
            ->orWhere('pokemon_tcg_sets.name', 'like', "%{$search}%")
            ->exists();

        $seriesSearchMatches = PokemonTcgSet::query()
            ->whereHas('series', function ($query) use ($search) {
                $query->where('pokemon_tcg_series.api_name', 'like', "%{$search}%")
                    ->orWhere('pokemon_tcg_series.name', 'like', "%{$search}%");
            })
            ->exists();

        $query = PokemonTcgCard::query()
            ->with([
                'set.series',
                'set.symbolAsset',
                'userCollections' => fn ($query) => $query
                    ->where('user_id', auth()->id()),
            ])
            ->where(function ($query) use ($search) {
                // Card name
                $query->where('pokemon_tcg_cards.api_name', 'like', "%{$search}%")

                    // Set name
                    ->orWhereHas('set', function ($setQuery) use ($search) {
                        $setQuery->where('pokemon_tcg_sets.api_name', 'like', "%{$search}%")
                            ->orWhere('pokemon_tcg_sets.name', 'like', "%{$search}%")

                            // Series name
                            ->orWhereHas('series', function ($seriesQuery) use ($search) {
                                $seriesQuery->where('pokemon_tcg_series.api_name', 'like', "%{$search}%")
                                    ->orWhere('pokemon_tcg_series.name', 'like', "%{$search}%");
                            });
                    });
            });

        if ($seriesSearchMatches) {
            $query->orderByDesc(
                PokemonTcgSet::query()
                    ->select('api_release_date')
                    ->whereColumn('pokemon_tcg_sets.id', 'pokemon_tcg_cards.set_id')
                    ->limit(1)
            )
                ->orderByRaw('CAST(pokemon_tcg_cards.api_local_id AS UNSIGNED) ASC')
                ->orderBy('pokemon_tcg_cards.api_local_id');
        } elseif ($setSearchMatches) {
            $query->orderByRaw('CAST(pokemon_tcg_cards.api_local_id AS UNSIGNED) ASC')
                ->orderBy('pokemon_tcg_cards.api_local_id');
        } else {
            $query->leftJoin(
                'pokemon_tcg_sets',
                'pokemon_tcg_sets.id',
                '=',
                'pokemon_tcg_cards.set_id'
            )
                ->select('pokemon_tcg_cards.*')
                ->orderByRaw('pokemon_tcg_sets.api_release_date IS NULL ASC')
                ->orderBy('pokemon_tcg_sets.api_release_date', 'ASC')
                ->orderByRaw('CAST(pokemon_tcg_cards.api_local_id AS UNSIGNED) ASC')
                ->orderBy('pokemon_tcg_cards.api_local_id');
        }

        return $query->paginate(25);
    }

    /**
     * Add one copy of a card variant to the collection.
     */
    public function addCardVariant(int $cardId, string $variantKey): void
    {
        $card = PokemonTcgCard::findOrFail($cardId);

        $variants = $card->api_variants ?? [];

        abort_unless(
            ($variants[$variantKey] ?? false) === true,
            422
        );

        DB::transaction(function () use ($cardId, $variantKey) {
            $collection = PokemonTcgUserCollection::query()
                ->where('user_id', auth()->id())
                ->where('card_id', $cardId)
                ->where('variant_key', $variantKey)
                ->lockForUpdate()
                ->first();

            if ($collection) {
                $collection->increment('quantity');
            } else {
                PokemonTcgUserCollection::create([
                    'user_id' => auth()->id(),
                    'card_id' => $cardId,
                    'variant_key' => $variantKey,
                    'quantity' => 1,
                ]);
            }
        });
    }

    /**
     * Remove one copy of a card variant from the collection.
     */
    public function removeCardVariant(int $cardId, string $variantKey): void
    {
        $collection = PokemonTcgUserCollection::query()
            ->where('user_id', auth()->id())
            ->where('card_id', $cardId)
            ->where('variant_key', $variantKey)
            ->first();

        if (! $collection) {
            return;
        }

        if ($collection->quantity > 1) {
            $collection->decrement('quantity');
        } else {
            $collection->delete();
        }
    }
};
?>

<div>

    <div class="relative mb-4">

        <input type="text"
               id="collection-search"
               wire:model.live.debounce.300ms="search"
               placeholder="{{ __('general.search_cards_placeholder') }}"
               class="w-full rounded-sm border border-gray-300 px-4 py-3 pr-12 text-sm transition-colors duration-200 focus:border-[var(--color-primary)] focus:ring-1 focus:ring-[var(--color-primary)]"/>

        @if ($search !== '')

            <button type="button"
                    wire:click="clearSearch"
                    wire:loading.attr="disabled"
                    wire:target="clearSearch"
                    aria-label="{{ __('general.clear_search') }}"
                    class="absolute inset-y-0 right-1 flex cursor-pointer items-center rounded-sm px-4 py-2 text-[var(--color-secondary)] transition-colors duration-200 hover:text-[var(--color-primary)] disabled:cursor-wait">

                <span wire:loading.remove wire:target="clearSearch">×</span>
                <span wire:loading wire:target="clearSearch" class="h-4 w-4 animate-spin rounded-full border-2 border-[var(--color-primary)] border-t-transparent"></span>

            </button>

        @endif

    </div>

    <div wire:loading.delay.flex wire:target="search,clearSearch" class="mb-3 items-center gap-2 text-sm text-gray-500">

        <span class="h-1 w-8 overflow-hidden rounded-full bg-gray-200">
            <span class="block h-full w-full origin-left animate-pulse rounded-full bg-[var(--color-primary)]"></span>
        </span>

    </div>

    <div wire:loading.class="opacity-40" wire:target="search,clearSearch" class="transition-opacity duration-300 ease-in-out">

        @if (mb_strlen(trim($search)) < 2)

            <p class="text-sm text-gray-500">{{ __('general.collection_search_minimum') }}</p>

        @else

            @if ($this->cards->isEmpty())

                <p class="text-sm text-gray-500">{{ __('general.collection_no_cards_found') }}</p>

            @else

                <div class="space-y-3">

                    @foreach ($this->cards as $card)

                        <div wire:key="card-{{ $card->id }}" class="rounded-lg border border-gray-200 bg-white p-4">

                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-[minmax(0,1fr)_10rem]">

                                <div class="flex items-start gap-4">

                                    @if ($card->displayImageUrl)

                                        <div class="w-28 shrink-0 self-start">

                                            <img src="{{ $card->displayImageUrl }}"
                                                 alt="{{ $card->displayName }}"
                                                 class="h-auto w-full rounded-md object-contain"
                                                 loading="lazy"/>

                                        </div>

                                    @endif

                                    <div class="min-w-0 flex-1 space-y-2">

                                        <h3 class="text-xl font-semibold text-gray-900 sm:text-2xl mb-1">{{ $card->displayName }}</h3>

                                        <div class="flex items-center gap-2">

                                            <p class="text-sm text-gray-600">{{ $card->set->displayName }}</p>

                                        </div>

                                        <p class="text-xs text-gray-400">
                                            <span class="font-medium">{{ __('general.collection_series') }}:</span>
                                            {{ $card->set->series->displayName }}
                                        </p>

                                        <div class="flex flex-wrap items-center gap-2">

                                            @if ($card->set->displaySymbolUrl)

                                                <img src="{{ $card->set->displaySymbolUrl }}"
                                                     alt=""
                                                     class="h-5 w-5 shrink-0 object-contain"
                                                     loading="lazy"/>

                                            @endif

                                            <span class="text-sm font-normal text-gray-400">#{{ $card->api_local_id }}/{{ $card->set->api_card_count_total }}</span>

                                        </div>

                                        <div class="flex flex-wrap items-center gap-2">

                                            @if ($card->api_rarity)

                                                <span class="rounded-full bg-gray-100 px-2 py-1 text-xs font-medium text-gray-700">{{ $card->api_rarity }}</span>

                                            @endif

                                            @if ($card->api_category)

                                                <span class="rounded-full bg-gray-100 px-2 py-1 text-xs font-medium text-gray-700">{{ $card->api_category }}</span>

                                            @endif

                                        </div>

                                    </div>

                                </div>

                                <div class="border-t border-gray-100 pt-4 sm:border-l sm:border-t-0 sm:pl-4 sm:pt-0">

                                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-1 sm:gap-4">

                                        @foreach (($card->api_variants ?? []) as $variantKey => $available)

                                            @if ($available === true)

                                                @php
                                                    $quantity = $card->userCollections
                                                        ->firstWhere('variant_key', $variantKey)
                                                        ?->quantity ?? 0;
                                                @endphp

                                                <div wire:key="card-{{ $card->id }}-variant-{{ $variantKey }}" class="space-y-2">

                                                    <span class="block text-xs font-medium text-gray-700">{{ __('general.collection_variant_' . $variantKey) }}</span>

                                                    <div class="flex items-center gap-2">

                                                        <button type="button"
                                                                wire:click="removeCardVariant({{ $card->id }}, @js($variantKey))"
                                                                @disabled($quantity === 0)
                                                                class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-sm border border-gray-300 text-gray-600 transition-colors duration-200 hover:bg-gray-100 disabled:cursor-not-allowed disabled:opacity-40"
                                                                aria-label="{{ __('general.collection_remove_one') }}">
                                                            −
                                                        </button>

                                                        <span class="min-w-5 flex-1 text-center text-sm font-semibold tabular-nums text-gray-900">{{ $quantity }}</span>

                                                        <button type="button"
                                                                wire:click="addCardVariant({{ $card->id }}, @js($variantKey))"
                                                                class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-sm bg-gradient text-white transition-colors duration-200"
                                                                aria-label="{{ __('general.collection_add_one') }}">
                                                            +
                                                        </button>

                                                    </div>

                                                </div>

                                            @endif

                                        @endforeach

                                    </div>

                                </div>

                            </div>

                        </div>

                    @endforeach

                </div>

                <div class="mt-4">{{ $this->cards->links() }}</div>

            @endif

        @endif

    </div>

</div>