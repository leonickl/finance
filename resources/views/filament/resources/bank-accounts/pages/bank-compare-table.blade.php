<x-filament-panels::page>
    <div class="flex items-center gap-x-3">
        <label class="text-sm font-medium text-gray-950 dark:text-white" for="dateTolerance">
            Match date tolerance (± days)
        </label>
        <x-filament::input.wrapper class="w-24">
            <x-filament::input
                id="dateTolerance"
                type="number"
                min="0"
                wire:model.live.debounce.300ms="dateTolerance"
            />
        </x-filament::input.wrapper>
    </div>

    {{ $this->table }}
</x-filament-panels::page>
