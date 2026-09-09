@props([
    'id' => 'global-search',
    'inputClass' => 'w-64',
    'panelClass' => 'w-80 end-0',
])

<div class="relative" data-search>
    <label for="{{ $id }}" class="sr-only">{{ __('Search') }}</label>

    <input id="{{ $id }}" type="search" autocomplete="off" data-search-input
        role="combobox" aria-expanded="false" aria-controls="{{ $id }}-results" aria-autocomplete="list"
        placeholder="{{ __('Search customers, leads, deals…') }}"
        data-search-url="{{ route('search') }}"
        class="{{ $inputClass }} border border-field dark:border-field-dark bg-surface dark:bg-surface-dark text-ink dark:text-ink-dark placeholder-muted dark:placeholder-muted-dark rounded text-sm py-1.5 focus:border-primary dark:focus:border-primary-dark focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30">

    <div id="{{ $id }}-results" data-search-results hidden
        class="{{ $panelClass }} absolute mt-1 max-h-96 overflow-y-auto rounded-md border border-field dark:border-field-dark bg-surface dark:bg-surface-dark shadow-soft-lg dark:shadow-none z-50"></div>
</div>
