<?php

use App\Models\PokemonTcgCard;
use App\Models\PokemonTcgSet;
use App\Models\PokemonTcgUserCollection;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

new class extends Component
{
    public int $setId;

    public string $cardSearch = '';

    public function getSetProperty()
    {
        return PokemonTcgSet::query()
            ->with('logoAsset')
            ->withCount('cards')
            ->findOrFail($this->setId);
    }

    public function getCollectionCardsCountProperty(): int
    {
        return PokemonTcgCard::query()
            ->where('set_id', $this->setId)
            ->whereHas('userCollections', function ($query) {
                $query->where('user_id', auth()->id());
            })
            ->count();
    }

    public function getCollectionQuantityProperty(): int
    {
        return PokemonTcgUserCollection::query()
            ->where('user_id', auth()->id())
            ->whereHas('card', function ($query) {
                $query->where('set_id', $this->setId);
            })
            ->sum('quantity');
    }

    public function getProgressPercentageProperty(): float
    {
        $totalCards = $this->set->cards_count;

        if ($totalCards <= 0) {
            return 0;
        }

        return min(
            100,
            ($this->collectionCardsCount / $totalCards) * 100
        );
    }

    public function getCardsProperty()
    {
        return PokemonTcgCard::query()
            ->where('set_id', $this->setId)
            ->when(trim($this->cardSearch) !== '', function ($query) {
                $search = trim($this->cardSearch);

                $query->where(function ($query) use ($search) {
                    $query->where('pokemon_tcg_cards.api_name', 'like', "%{$search}%")
                        ->orWhere('pokemon_tcg_cards.name', 'like', "%{$search}%")
                        ->orWhere('pokemon_tcg_cards.api_local_id', 'like', "%{$search}%");
                });
            })
            ->with([
                'userCollections' => function ($query) {
                    $query->where('user_id', auth()->id());
                },
            ])
            ->orderByRaw('CAST(api_local_id AS UNSIGNED) ASC')
            ->orderBy('api_local_id')
            ->get();
    }

    public function addCardVariant(int $cardId, string $variantKey): void
    {
        $card = PokemonTcgCard::query()
            ->where('set_id', $this->setId)
            ->findOrFail($cardId);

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

<div class="flex min-h-full flex-col bg-white">

    <div class="sticky top-0 z-10 border-b border-gray-200 bg-white px-6 py-5">

        <div class="flex items-start justify-between gap-4">

            <div class="min-w-0">

                <h2 class="text-xl font-bold text-gray-900">
                    {{ $this->set->displayName }}
                </h2>

                <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-gray-500">

                    <span>
                        {{ $this->collectionCardsCount }} / {{ $this->set->cards_count }} {{ __('general.collection_cards') }}
                    </span>

                    <span>
                        {{ $this->collectionQuantity }} {{ __('general.collection_copies') }}
                    </span>

                    <span class="font-semibold text-gray-700">
                        {{ number_format($this->progressPercentage, 1) }}%
                    </span>

                </div>

            </div>

            <button type="button"
                    wire:click="$dispatch('close-set')"
                    class="flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-md text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-900"
                    aria-label="Close">
                <span class="text-xl">×</span>
            </button>

        </div>

        <div class="mt-4 h-2 overflow-hidden rounded-full bg-gray-100">

            <div class="h-full rounded-full bg-[var(--color-primary)] transition-all duration-300"
                 style="width: {{ $this->progressPercentage }}%">
            </div>

        </div>

    </div>

    <div class="flex-1 px-6 py-6">

        <div class="mb-6">

            <input type="text"
                   wire:model.live.debounce.300ms="cardSearch"
                   placeholder="{{ __('general.search_cards_placeholder') }}"
                   class="w-full max-w-xl rounded-lg border border-gray-200 bg-white px-4 py-3 text-sm transition-colors duration-200 focus:border-[var(--color-primary)] focus:ring-1 focus:ring-[var(--color-primary)]"/>

        </div>

        <div wire:loading.delay.flex wire:target="cardSearch" class="mb-3 items-center gap-2 text-sm text-gray-500">

            {{ __('general.collection_searching') }}

            <span class="h-1 w-8 overflow-hidden rounded-full bg-gray-200">
                <span class="block h-full w-full origin-left animate-pulse rounded-full bg-[var(--color-primary)]"></span>
            </span>

        </div>

        <div wire:loading.class="opacity-40" wire:target="cardSearch" class="transition-opacity duration-300 ease-in-out">

            @if ($this->cards->isEmpty())

                <p class="rounded-lg border border-dashed border-gray-300 p-8 text-center text-sm text-gray-500">
                    {{ __('general.collection_no_cards_found') }}
                </p>

            @else

                <div class="grid grid-cols-2 gap-4 sm:grid-cols-4 lg:grid-cols-6">

                    @foreach ($this->cards as $card)

                        @php
                            $owned = $card->userCollections->isNotEmpty();
                        @endphp

                        <div wire:key="collection-detail-card-{{ $card->id }}"
                             class="group min-w-0 transition-all duration-200">

                            <div class="overflow-hidden rounded-lg">

                                @if ($card->displayImageUrl)

                                    <img src="{{ $card->displayImageUrl }}"
                                         alt="{{ $card->displayName }}"
                                         class="aspect-[3/4] h-auto w-full object-contain transition-all duration-300 {{ $owned ? 'opacity-100' : 'opacity-50 group-hover:opacity-80' }}"
                                         loading="lazy"/>

                                @endif

                            </div>

                            <div class="mt-2.5 space-y-2">

                                <div class="min-w-0 mb-0">

                                    <p class="truncate text-xs font-semibold text-gray-900">
                                        {{ $card->displayName }}
                                    </p>

                                    <p class="mt-0.5 text-xs text-gray-400">
                                        #{{ $card->api_local_id }}/{{ $this->set->api_card_count_total }}
                                    </p>

                                </div>

                                @if ($card->api_rarity)

                                    <p class="truncate text-xs text-gray-500">
                                        {{ $card->api_rarity }}
                                    </p>

                                @endif

                                <div class="space-y-1.5 border-t border-gray-100 pt-2">

                                    @foreach (($card->api_variants ?? []) as $variantKey => $available)

                                        @if ($available === true)

                                            @php
                                                $quantity = $card->userCollections
                                                    ->firstWhere('variant_key', $variantKey)
                                                    ?->quantity ?? 0;
                                            @endphp

                                            <div wire:key="card-{{ $card->id }}-variant-{{ $variantKey }}"
                                                 class="flex items-center justify-between gap-1 rounded-md bg-gray-50 px-1.5 py-1">

                                                <span class="min-w-0 truncate text-xs font-medium text-gray-600">
                                                    {{ __('general.collection_variant_' . $variantKey) }}
                                                </span>

                                                <div class="flex shrink-0 items-center gap-1">

                                                    <button type="button"
                                                            wire:click="removeCardVariant({{ $card->id }}, @js($variantKey))"
                                                            @disabled($quantity === 0)
                                                            class="flex h-6 w-6 cursor-pointer items-center justify-center rounded-md border border-gray-200 bg-white text-xs text-gray-600 transition-colors hover:bg-gray-100 disabled:cursor-not-allowed disabled:opacity-30"
                                                            aria-label="{{ __('general.collection_remove_one') }}">
                                                        −
                                                    </button>

                                                    <span class="min-w-4 text-center text-xs font-semibold tabular-nums text-gray-900">
                                                        {{ $quantity }}
                                                    </span>

                                                    <button type="button"
                                                            wire:click="addCardVariant({{ $card->id }}, @js($variantKey))"
                                                            class="flex h-6 w-6 cursor-pointer items-center justify-center rounded-md bg-gradient text-xs text-white transition-colors duration-200"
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

                    @endforeach

                </div>

            @endif

        </div>

    </div>

</div>