<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="min-w-0">
                <h2 class="text-2xl font-semibold tracking-tight text-ink dark:text-ink-dark">
                    {{ __('Review suggestions') }}
                </h2>
                <p class="mt-1 flex items-baseline gap-3 text-sm text-muted dark:text-muted-dark">
                    <a href="{{ route('deals.show', $deal) }}" class="font-medium text-primary-strong dark:text-primary-dark-strong hover:underline truncate">
                        {{ $deal->title }}
                    </a>
                    <x-deal-stage-badge :stage="$deal->stage" />
                    <span class="whitespace-nowrap">${{ number_format($deal->value, 2) }}</span>
                </p>
            </div>

            <a href="{{ route('deals.show', $deal) }}" class="text-sm text-muted dark:text-muted-dark hover:text-ink dark:hover:text-ink-dark whitespace-nowrap">
                {{ __('Back to deal') }}
            </a>
        </div>
    </x-slot>

    <div class="pb-16">
        <div class="max-w-3xl space-y-6">

            {{-- The notes as pasted, read-only. Shown so the evidence on each
                 suggestion can be checked against the source. --}}
            <div class="bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none overflow-hidden rounded-md">
                <div class="p-6">
                    <h3 class="text-base font-semibold text-ink dark:text-ink-dark">{{ __('Notes') }}</h3>
                    <p class="mt-3 text-sm text-ink dark:text-ink-dark whitespace-pre-line">{{ $notes }}</p>
                </div>
            </div>

            @if ($failed ?? false)
                {{-- The model never answered. The notes are intact above and in
                     the retry below, so nothing has to be retyped. --}}
                <div class="bg-surface dark:bg-surface-dark border border-error dark:border-error-dark shadow-soft dark:shadow-none overflow-hidden rounded-md">
                    <div class="p-6">
                        <h3 class="text-base font-semibold text-error dark:text-error-dark">{{ __('Suggestions unavailable') }}</h3>
                        <p class="mt-2 text-sm text-muted dark:text-muted-dark">
                            {{ __('The suggestion service did not respond, so there is nothing to review. Your notes are kept above — nothing has been saved, and nothing on the deal has changed.') }}
                        </p>

                        <div class="mt-4 flex items-center gap-4">
                            <form method="POST" action="{{ route('deals.meeting-notes.review', $deal) }}">
                                @csrf
                                <input type="hidden" name="notes" value="{{ $notes }}">
                                <x-primary-button>{{ __('Try again') }}</x-primary-button>
                            </form>

                            <a href="{{ route('deals.show', $deal) }}" class="text-sm text-muted dark:text-muted-dark hover:text-ink dark:hover:text-ink-dark">
                                {{ __('Back to deal') }}
                            </a>
                        </div>

                        <p class="mt-4 text-sm text-muted dark:text-muted-dark">
                            {{ __('You can also log these notes on the deal as an ordinary activity instead.') }}
                        </p>
                    </div>
                </div>
            @elseif ($result->isEmpty())
                <div class="bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none overflow-hidden rounded-md">
                    <div class="p-6">
                        <h3 class="text-base font-semibold text-ink dark:text-ink-dark">{{ __('No suggestions') }}</h3>
                        <p class="mt-2 text-sm text-muted dark:text-muted-dark">
                            {{ __('Nothing in these notes looked like a stage change, a budget figure or a next step. The deal has not been changed.') }}
                        </p>

                        <div class="mt-4">
                            <a href="{{ route('deals.show', $deal) }}">
                                <x-secondary-button type="button">{{ __('Back to deal') }}</x-secondary-button>
                            </a>
                        </div>
                    </div>
                </div>
            @else
                <form method="POST" action="{{ route('deals.meeting-notes.apply', $deal) }}" class="space-y-6">
                    @csrf

                    {{-- The notes travel with the form so the applied changes can
                         be logged against what was actually read. seen_* record
                         the deal as it was when these suggestions were made, so
                         apply() can refuse them if it has since moved on. --}}
                    <input type="hidden" name="notes" value="{{ $notes }}">
                    <input type="hidden" name="seen_stage" value="{{ $seenStage }}">
                    <input type="hidden" name="seen_stage_changed_at" value="{{ $seenStageChangedAt }}">

                    <p class="text-sm text-muted dark:text-muted-dark">
                        {{ trans_choice('{1} :count suggestion found. Tick what you want to keep — you can edit any of it first.|[2,*] :count suggestions found. Tick what you want to keep — you can edit any of it first.', $result->count(), ['count' => $result->count()]) }}
                    </p>

                    @foreach ($result->stageChanges as $i => $suggestion)
                        <div class="bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none overflow-hidden rounded-md">
                            <div class="p-6">
                                <label for="stage-accepted-{{ $i }}" class="flex items-center gap-2">
                                    <input type="checkbox" id="stage-accepted-{{ $i }}" name="stage_changes[{{ $i }}][accepted]" value="1"
                                        class="border-field dark:border-field-dark bg-surface dark:bg-surface-dark text-primary dark:text-primary-dark rounded focus:ring-primary/30 dark:focus:ring-primary-dark/30">
                                    <span class="text-base font-semibold text-ink dark:text-ink-dark">{{ __('Change stage') }}</span>
                                </label>

                                <p class="mt-2 text-sm text-muted dark:text-muted-dark">
                                    {{ __('Evidence') }}: <span class="text-ink dark:text-ink-dark">{{ $suggestion->evidence }}</span>
                                </p>

                                <dl class="mt-3 text-sm">
                                    <dt class="inline font-medium text-muted dark:text-muted-dark">{{ __('Currently') }}:</dt>
                                    <dd class="inline text-ink dark:text-ink-dark">{{ $deal->stage->label() }}</dd>
                                </dl>

                                <div class="mt-4">
                                    <x-input-label :for="'stage-to-'.$i" value="{{ __('Move to') }}" />
                                    <select id="stage-to-{{ $i }}" name="stage_changes[{{ $i }}][to]"
                                        class="mt-1 block w-full border border-field dark:border-field-dark bg-surface dark:bg-surface-dark text-ink dark:text-ink-dark rounded focus:border-primary dark:focus:border-primary-dark focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30">
                                        @foreach (\App\Enums\DealStage::cases() as $case)
                                            <option value="{{ $case->value }}" @selected($suggestion->to === $case)>{{ $case->label() }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>
                    @endforeach

                    @foreach ($result->budgetChanges as $i => $suggestion)
                        <div class="bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none overflow-hidden rounded-md">
                            <div class="p-6">
                                <label for="budget-accepted-{{ $i }}" class="flex items-center gap-2">
                                    <input type="checkbox" id="budget-accepted-{{ $i }}" name="budget_changes[{{ $i }}][accepted]" value="1"
                                        class="border-field dark:border-field-dark bg-surface dark:bg-surface-dark text-primary dark:text-primary-dark rounded focus:ring-primary/30 dark:focus:ring-primary-dark/30">
                                    <span class="text-base font-semibold text-ink dark:text-ink-dark">{{ __('Update value') }}</span>
                                </label>

                                <p class="mt-2 text-sm text-muted dark:text-muted-dark">
                                    {{ __('Evidence') }}: <span class="text-ink dark:text-ink-dark">{{ $suggestion->evidence }}</span>
                                </p>

                                <dl class="mt-3 text-sm">
                                    <dt class="inline font-medium text-muted dark:text-muted-dark">{{ __('Currently') }}:</dt>
                                    <dd class="inline text-ink dark:text-ink-dark">${{ number_format($deal->value, 2) }}</dd>
                                </dl>

                                <div class="mt-4">
                                    <x-input-label :for="'budget-amount-'.$i" value="{{ __('New value') }}" />
                                    <x-text-input :id="'budget-amount-'.$i" :name="'budget_changes['.$i.'][amount]'"
                                        type="number" step="0.01" min="0" class="mt-1 block w-full"
                                        :value="$suggestion->amount" />
                                </div>
                            </div>
                        </div>
                    @endforeach

                    @foreach ($result->nextSteps as $i => $suggestion)
                        <div class="bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none overflow-hidden rounded-md">
                            <div class="p-6">
                                <label for="next-step-accepted-{{ $i }}" class="flex items-center gap-2">
                                    <input type="checkbox" id="next-step-accepted-{{ $i }}" name="next_steps[{{ $i }}][accepted]" value="1"
                                        class="border-field dark:border-field-dark bg-surface dark:bg-surface-dark text-primary dark:text-primary-dark rounded focus:ring-primary/30 dark:focus:ring-primary-dark/30">
                                    <span class="text-base font-semibold text-ink dark:text-ink-dark">{{ __('Add next step') }}</span>
                                </label>

                                <p class="mt-2 text-sm text-muted dark:text-muted-dark">
                                    {{ __('Evidence') }}: <span class="text-ink dark:text-ink-dark">{{ $suggestion->evidence }}</span>
                                </p>

                                <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
                                    <div class="sm:col-span-2">
                                        <x-input-label :for="'next-step-body-'.$i" value="{{ __('Step') }}" />
                                        <x-text-input :id="'next-step-body-'.$i" :name="'next_steps['.$i.'][body]'"
                                            type="text" class="mt-1 block w-full" :value="$suggestion->body" />
                                    </div>

                                    <div>
                                        <x-input-label :for="'next-step-due-at-'.$i" value="{{ __('Due') }}" />
                                        <x-text-input :id="'next-step-due-at-'.$i" :name="'next_steps['.$i.'][due_at]'"
                                            type="date" class="mt-1 block w-full" :value="$suggestion->dueAt?->format('Y-m-d')" />
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach

                    <div class="flex items-center justify-end gap-4">
                        <a href="{{ route('deals.show', $deal) }}" class="text-sm text-muted dark:text-muted-dark hover:text-ink dark:hover:text-ink-dark">
                            {{ __('Cancel') }}
                        </a>
                        <x-primary-button>{{ __('Apply selected') }}</x-primary-button>
                    </div>
                </form>
            @endif

        </div>
    </div>
</x-app-layout>
