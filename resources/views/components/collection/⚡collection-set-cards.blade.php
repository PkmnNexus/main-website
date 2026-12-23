<?php

use Livewire\Component;

new class extends Component
{
    public int $setId;

    public string $setName;

    public ?string $setLogoUrl = null;

    public int $collectionCardsCount = 0;

    public int $collectionQuantity = 0;

    public int $totalCardCount = 0;

    public function getProgressPercentageProperty(): float
    {
        if ($this->totalCardCount <= 0) {
            return 0;
        }

        return min(
            100,
            ($this->collectionCardsCount / $this->totalCardCount) * 100
        );
    }

    public function getIsCompleteProperty(): bool
    {
        return $this->totalCardCount > 0
            && $this->collectionCardsCount >= $this->totalCardCount;
    }
};
?>

<button type="button"
        wire:click="$dispatch('open-set', { setId: {{ $setId }} })"
        class="flex min-h-36 w-full cursor-pointer flex-col justify-between rounded-lg border bg-white p-3 text-left transition-all duration-200 hover:-translate-y-0.5 hover:border-gray-300 hover:shadow-md {{ $this->isComplete ? 'border-yellow-400' : 'border-gray-200' }}">

    <div class="flex min-h-16 w-full items-center justify-center">

        @if ($setLogoUrl)

            <img src="{{ $setLogoUrl }}"
                 alt="{{ $setName }}"
                 class="max-h-14 max-w-full object-contain"
                 loading="lazy"/>

        @else

            <span class="text-sm font-semibold text-gray-900">
                {{ $setName }}
            </span>

        @endif

    </div>

    <div class="mt-3 w-full">

        <p class="truncate text-sm font-semibold text-gray-900">
            {{ $setName }}
        </p>

        <div class="mt-2 flex items-center justify-between gap-2">

            <span class="text-xs text-gray-500">
                {{ $collectionCardsCount }} / {{ $totalCardCount }}
            </span>

            <span class="text-xs font-semibold tabular-nums {{ $this->isComplete ? 'text-yellow-600' : 'text-gray-700' }}">
                {{ number_format($this->progressPercentage, 1) }}%
            </span>

        </div>

        <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-gray-100">

            <div class="h-full rounded-full transition-all duration-300 {{ $this->isComplete ? 'bg-yellow-400' : 'bg-[var(--color-primary)]' }}"
                 style="width: {{ $this->progressPercentage }}%">
            </div>

        </div>

    </div>

</button>