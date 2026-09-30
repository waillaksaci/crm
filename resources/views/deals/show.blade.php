<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="flex items-baseline gap-3 min-w-0">
                <h2 class="text-2xl font-semibold tracking-tight text-ink dark:text-ink-dark truncate">
                    {{ $deal->title }}
                </h2>

                <x-deal-stage-badge :stage="$deal->stage" />

                <span class="text-sm text-muted dark:text-muted-dark whitespace-nowrap">
                    ${{ number_format($deal->value, 2) }}
                </span>
            </div>

            <div class="flex items-center gap-4">
                <a href="{{ route('deals.index') }}" class="text-sm text-muted dark:text-muted-dark hover:text-ink dark:hover:text-ink-dark">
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

                {{-- Left column on purpose: the right column is hidden for
                     closed deals, and writing up the call that lost a deal is
                     still worth doing. --}}
                <div class="bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none overflow-hidden rounded-md">
                    <div class="p-6">
                        <h3 class="text-base font-semibold text-ink dark:text-ink-dark">{{ __('Meeting notes') }}</h3>
                        <p class="mt-1 text-sm text-muted dark:text-muted-dark">
                            {{ __('Paste notes from a call to see suggested updates. Nothing is saved until you review and apply them.') }}
                        </p>

                        <form method="POST" action="{{ route('deals.meeting-notes.review', $deal) }}" class="mt-4">
                            @csrf

                            <div>
                                <label for="meeting-notes" class="sr-only">{{ __('Meeting notes') }}</label>
                                <textarea id="meeting-notes" name="notes" rows="6" required
                                    placeholder="{{ __('Spoke to their CTO. Budget: $12,000. Sending the proposal Friday…') }}"
                                    class="block w-full border border-field dark:border-field-dark bg-surface dark:bg-surface-dark text-ink dark:text-ink-dark placeholder-muted dark:placeholder-muted-dark rounded text-sm focus:border-primary dark:focus:border-primary-dark focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30">{{ old('notes') }}</textarea>
                                <x-input-error :messages="$errors->get('notes')" class="mt-2" />
                            </div>

                            <div class="mt-3 flex justify-end">
                                <x-primary-button>{{ __('Review suggestions') }}</x-primary-button>
                            </div>
                        </form>
                    </div>
                </div>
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
