<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="flex items-baseline gap-3 min-w-0">
                <h2 class="text-2xl font-semibold tracking-tight text-ink truncate">
                    {{ $deal->title }}
                </h2>

                <x-deal-stage-badge :stage="$deal->stage" />

                <span class="text-sm text-muted whitespace-nowrap">
                    ${{ number_format($deal->value, 2) }}
                </span>
            </div>

            <div class="flex items-center gap-4">
                <a href="{{ route('deals.index') }}" class="text-sm text-muted hover:text-ink">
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
                <div class="bg-surface border border-line overflow-hidden rounded-md">
                    <div class="p-6">
                        <h3 class="text-base font-semibold text-ink">{{ __('Details') }}</h3>

                        <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                            <div>
                                <dt class="text-sm font-medium text-muted">{{ __('Customer') }}</dt>
                                <dd class="mt-1 text-sm text-ink">
                                    <a href="{{ route('customers.show', $deal->customer) }}" class="font-medium text-ink hover:underline">
                                        {{ $deal->customer->company_name }}
                                    </a>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-muted">{{ __('Expected close') }}</dt>
                                <dd class="mt-1 text-sm text-ink">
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
                    <div class="bg-surface border border-line overflow-hidden rounded-md">
                        <div class="p-6">
                            <h3 class="text-base font-semibold text-ink">{{ __('Change Stage') }}</h3>

                            <form method="POST" action="{{ route('deals.stage', $deal) }}" class="mt-4 space-y-4">
                                @csrf
                                @method('PATCH')

                                <div>
                                    <x-input-label for="stage" value="Stage" />
                                    <select id="stage" name="stage"
                                        class="mt-1 block w-full border border-line bg-surface text-ink rounded focus:border-ink focus:ring-1 focus:ring-ink/20">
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
