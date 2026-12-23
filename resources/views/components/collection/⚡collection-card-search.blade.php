<?php

use App\Models\PokemonTcgCard;
use App\Models\PokemonTcgUserCollection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Reactive;
use Livewire\Component;

new class extends Component
{
    #[Reactive]
    public string $search = '';

    public function getCardsProperty()
    {
        $search = trim($this->search);

        if (mb_strlen($search) < 2) {
            return collect();
        }

        return PokemonTcgCard::query()
            ->with([
                'set',
                'userCollections' => fn ($query) => $query
                    ->where('user_id', auth()->id()),
            ])
            ->whereHas('userCollections', function ($query) {
                $query->where('user_id', auth()->id());
            })
            ->where(function ($query) use ($search) {
                $query->where('pokemon_tcg_cards.api_name', 'like', "%{$search}%")
                    ->orWhere('pokemon_tcg_cards.name', 'like', "%{$search}%")
                    ->orWhere('pokemon_tcg_cards.api_local_id', 'like', "%{$search}%")
                    ->orWhereHas('set', function ($setQuery) use ($search) {
                        $setQuery->where('api_name', 'like', "%{$search}%")
                            ->orWhere('name', 'like', "%{$search}%")
                            ->orWhereHas('series', function ($seriesQuery) use ($search) {
                                $seriesQuery->where('api_name', 'like', "%{$search}%")
                                    ->orWhere('name', 'like', "%{$search}%");
                            });
                    });
            })
            ->orderBy('api_name')
            ->get();
    }

    public function addCardVariant(int $cardId, string $variantKey): void
    {
        $card = PokemonTcgCard::query()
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

<div>

    @if ($this->cards->isEmpty())

        <p class="rounded-lg border border-dashed border-gray-300 p-8 text-center text-sm text-gray-500">
            {{ __('general.collection_no_cards_found') }}
        </p>

    @else

        <div class="grid grid-cols-2 gap-4 sm:grid-cols-4 lg:grid-cols-5">

            @foreach ($this->cards as $card)

                <div wire:key="collection-search-card-{{ $card->id }}"
                     class="group min-w-0 transition-all duration-200">

                    <div class="overflow-hidden rounded-lg">

                        @if ($card->displayImageUrl)

                            <img src="{{ $card->displayImageUrl }}"
                                 alt="{{ $card->displayName }}"
                                 class="aspect-[3/4] h-auto w-full object-contain transition-all duration-300"
                                 loading="lazy"/>

                        @endif

                    </div>

                    <div class="mt-2.5 space-y-2">

                        <div class="min-w-0 mb-0">

                            <p class="truncate text-xs font-semibold text-gray-900">
                                {{ $card->displayName }}
                            </p>

                            <p class="mt-0.5 truncate text-xs text-gray-400">
                                {{ $card->set->displayName }} · #{{ $card->api_local_id }}/{{ $card->set->api_card_count_total }}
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

                                    <div wire:key="search-card-{{ $card->id }}-variant-{{ $variantKey }}"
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