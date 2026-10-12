<x-app-layout>
    <x-slot name="header">
        {{-- When the title and the actions do not fit on one row, the actions
             take a row of their own and the title truncates on the first. --}}
        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2">
            <div class="flex items-baseline gap-3 min-w-0 max-w-full">
                <h2 class="text-2xl font-semibold tracking-tight text-ink dark:text-ink-dark truncate" title="{{ $deal->title }}">
                    {{ $deal->title }}
                </h2>

                <x-deal-stage-badge :stage="$deal->stage" />

                <span class="text-sm text-muted dark:text-muted-dark whitespace-nowrap">
                    ${{ number_format($deal->value, 2) }}
                </span>
            </div>

            <div class="flex items-center gap-4 shrink-0">
                <a href="{{ route('deals.index') }}" class="text-sm text-muted dark:text-muted-dark hover:text-ink dark:hover:text-ink-dark whitespace-nowrap">
                    {{ __('Back to deals') }}
                </a>

                <a href="{{ route('deals.edit', $deal) }}">
                    <x-secondary-button type="button">{{ __('Edit') }}</x-secondary-button>
                </a>

                <form method="POST" action="{{ route('deals.destroy', $deal) }}"
                    onsubmit="return confirm('{{ __('Delete this deal? This cannot be undone.') }}');">
                    @csrf
                    @method('DELETE')
                    <x-danger-button type="submit">{{ __('Delete') }}</x-danger-button>
                </form>
            </div>
        </div>
    </x-slot>

    <div class="pb-16">
        <div class="mb-6">
            <x-deal-stage-track :stage="$deal->stage" />
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3 lg:items-start">

            <div class="lg:col-span-2 space-y-6">
                <div class="bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none overflow-hidden rounded-md">
                    <div class="p-6">
                        <h3 class="text-base font-semibold text-ink dark:text-ink-dark">{{ __('Details') }}</h3>

                        <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                            <div>
                                <dt class="text-sm font-medium text-muted dark:text-muted-dark">{{ __('Customer') }}</dt>
                                <dd class="mt-1 text-sm text-ink dark:text-ink-dark">
                                    <a href="{{ route('customers.show', $deal->customer) }}" class="font-medium text-primary-strong dark:text-primary-dark-strong hover:underline">
                                        {{ $deal->customer->company_name }}
                                    </a>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-muted dark:text-muted-dark">{{ __('Expected close') }}</dt>
                                <dd class="mt-1 text-sm text-ink dark:text-ink-dark">
                                    {{ $deal->expected_close_date?->format('M j, Y') ?? '—' }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </div>

                <x-activity-timeline :subject="$deal" type="deals" />
            </div>

            @unless ($deal->stage->isClosed())
                <div class="space-y-6">
                    <x-deal-health-panel :deal="$deal" />

                    <div class="bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none overflow-hidden rounded-md">
                        <div class="p-6">
                            <h3 class="text-base font-semibold text-ink dark:text-ink-dark">{{ __('Change Stage') }}</h3>

                            <form method="POST" action="{{ route('deals.stage', $deal) }}" class="mt-4 space-y-4">
                                @csrf
                                @method('PATCH')

                                <div>
                                    <x-input-label for="stage" value="Stage" />
                                    <select id="stage" name="stage"
                                        class="mt-1 block w-full border border-field dark:border-field-dark bg-surface dark:bg-surface-dark text-ink dark:text-ink-dark rounded focus:border-primary dark:focus:border-primary-dark focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30">
                                        @foreach (\App\Enums\DealStage::cases() as $case)
                                            <option value="{{ $case->value }}" @selected($deal->stage === $case)>{{ $case->label() }}</option>
                                        @endforeach
                                    </select>
                                    <x-input-error :messages="$errors->get('stage')" class="mt-2" />
                                </div>

                                <x-primary-button>{{ __('Update Stage') }}</x-primary-button>
                            </form>
                        </div>
                    </div>
                </div>
            @endunless

        </div>
    </div>
</x-app-layout>
