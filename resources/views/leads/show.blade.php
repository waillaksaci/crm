<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="flex items-baseline gap-3 min-w-0">
                <h2 class="text-2xl font-semibold tracking-tight text-ink dark:text-ink-dark truncate">
                    {{ $lead->name }}
                </h2>

                <x-lead-status-badge :status="$lead->status" />

                @if ($lead->company)
                    <span class="text-sm text-muted dark:text-muted-dark truncate">{{ $lead->company }}</span>
                @endif
            </div>

            <div class="flex items-center gap-4">
                <a href="{{ route('leads.index') }}" class="text-sm text-muted dark:text-muted-dark hover:text-ink dark:hover:text-ink-dark">
                    {{ __('Back to leads') }}
                </a>

                @if ($lead->status !== \App\Enums\LeadStatus::Converted)
                    <a href="{{ route('leads.edit', $lead) }}">
                        <x-secondary-button type="button">{{ __('Edit') }}</x-secondary-button>
                    </a>

                    <form method="POST" action="{{ route('leads.destroy', $lead) }}"
                        onsubmit="return confirm('{{ __('Delete this lead? This cannot be undone.') }}');">
                        @csrf
                        @method('DELETE')
                        <x-danger-button type="submit">{{ __('Delete') }}</x-danger-button>
                    </form>
                @endif
            </div>
        </div>
    </x-slot>

    <div class="pb-16 space-y-6">

        @if ($lead->status === \App\Enums\LeadStatus::Converted && $lead->customer)
            <div class="bg-badge-success-tint dark:bg-badge-dark-success-tint border border-badge-success-text/20 dark:border-badge-dark-success-text/30 text-badge-success-text dark:text-badge-dark-success-text text-sm rounded-md px-4 py-3">
                {{ __('This lead was converted to a customer.') }}
                <a href="{{ route('customers.show', $lead->customer) }}" class="font-medium underline hover:no-underline">
                    {{ __('View :company', ['company' => $lead->customer->company_name]) }}
                </a>
            </div>
        @endif

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3 lg:items-start">

            <div class="lg:col-span-2 space-y-6">
                <div class="bg-surface dark:bg-elevated-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none overflow-hidden rounded-md">
                    <div class="p-6">
                        <h3 class="text-base font-semibold text-ink dark:text-ink-dark">{{ __('Details') }}</h3>

                        <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                            <div>
                                <dt class="text-sm font-medium text-muted dark:text-muted-dark">{{ __('Company') }}</dt>
                                <dd class="mt-1 text-sm text-ink dark:text-ink-dark">{{ $lead->company ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-muted dark:text-muted-dark">{{ __('Source') }}</dt>
                                <dd class="mt-1 text-sm text-ink dark:text-ink-dark">{{ $lead->source ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-muted dark:text-muted-dark">{{ __('Email') }}</dt>
                                <dd class="mt-1 text-sm text-ink dark:text-ink-dark">{{ $lead->email ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-muted dark:text-muted-dark">{{ __('Phone') }}</dt>
                                <dd class="mt-1 text-sm text-ink dark:text-ink-dark">{{ $lead->phone ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-muted dark:text-muted-dark">{{ __('Created') }}</dt>
                                <dd class="mt-1 text-sm text-ink dark:text-ink-dark">{{ $lead->created_at->format('M j, Y') }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>

                <x-activity-timeline :subject="$lead" type="leads" />
            </div>

            @if ($lead->status !== \App\Enums\LeadStatus::Converted)
                <div class="space-y-6">
                    <div class="bg-surface dark:bg-elevated-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none overflow-hidden rounded-md">
                        <div class="p-6">
                            <h3 class="text-base font-semibold text-ink dark:text-ink-dark">{{ __('Convert to Customer') }}</h3>
                            <p class="mt-1 text-sm text-muted dark:text-muted-dark">
                                {{ __('Turns this lead into a customer with a primary contact. Optionally start an initial deal.') }}
                            </p>

                            <form method="POST" action="{{ route('leads.convert', $lead) }}" class="mt-4 space-y-4"
                                onsubmit="return confirm('{{ __('Convert this lead to a customer? This cannot be undone.') }}');">
                                @csrf

                                <div>
                                    <x-input-label for="deal_title" value="Deal title (optional)" />
                                    <x-text-input id="deal_title" name="deal_title" type="text" class="mt-1 block w-full"
                                        value="{{ old('deal_title') }}" />
                                    <x-input-error :messages="$errors->get('deal_title')" class="mt-2" />
                                </div>

                                <div>
                                    <x-input-label for="deal_value" value="Deal value (optional)" />
                                    <x-text-input id="deal_value" name="deal_value" type="number" step="0.01" min="0"
                                        class="mt-1 block w-full" value="{{ old('deal_value') }}" />
                                    <x-input-error :messages="$errors->get('deal_value')" class="mt-2" />
                                </div>

                                <x-primary-button>{{ __('Convert to Customer') }}</x-primary-button>
                            </form>
                        </div>
                    </div>
                </div>
            @endif

        </div>
    </div>
</x-app-layout>
