@props(['action', 'noun' => 'records', 'id'])

{{--
    The form stands on its own rather than wrapping the table: rows carry their
    own delete forms, and nesting one form inside another is invalid HTML that
    browsers resolve by dropping the inner one. Checkboxes and action buttons
    join this form by id instead.

    Row checkboxes are plain name="ids[]" inputs and each action is a submit
    button carrying its own name="action" value, so the feature works without
    JavaScript; Alpine only drives select-all, the count, and confirmation.
--}}
<form id="{{ $id }}" method="POST" action="{{ $action }}" class="hidden">
    @csrf
</form>

<div x-data="{
        count: 0,
        boxes() { return [...$el.querySelectorAll('[data-bulk-row]')] },
        sync() { this.count = this.boxes().filter((box) => box.checked).length },
        toggleAll(checked) { this.boxes().forEach((box) => box.checked = checked); this.sync() },
        clear() {
            this.toggleAll(false)
            const all = $el.querySelector('[data-bulk-all]')
            if (all) { all.checked = false }
        },
    }"
    @change="sync()">

    <div x-show="count > 0" x-cloak
        class="flex flex-wrap items-center gap-3 px-6 py-3 border-b border-line dark:border-line-dark bg-canvas dark:bg-surface-dark">

        <span class="text-sm font-medium text-ink dark:text-ink-dark">
            <span x-text="count"></span>
            <span x-text="count === 1 ? '{{ __(Str::singular($noun)) }} selected' : '{{ __($noun) }} selected'"></span>
        </span>

        <div class="flex flex-wrap items-center gap-2">
            {{ $actions }}
        </div>

        <button type="button" @click="clear()"
            class="ms-auto text-sm text-muted dark:text-muted-dark hover:text-ink dark:hover:text-ink-dark">
            {{ __('Clear selection') }}
        </button>
    </div>

    {{ $slot }}
</div>
