<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="text-2xl font-semibold tracking-tight text-ink">
                {{ $lead->name }}
            </h2>

            <div class="flex items-center gap-4">
                <a href="{{ route('leads.index') }}" class="text-sm text-muted hover:text-ink">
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

    <div class="pb-16">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if ($lead->status === \App\Enums\LeadStatus::Converted && $lead->customer)
                <div class="bg-badge-green/10 border border-badge-green/20 text-badge-green text-sm rounded-md px-4 py-3">
                    {{ __('This lead was converted to a customer.') }}
                    <a href="{{ route('customers.show', $lead->customer) }}" class="font-medium underline hover:no-underline">
                        {{ __('View :company', ['company' => $lead->customer->company_name]) }}
                    </a>
                </div>
            @endif

            <div class="bg-surface border border-line overflow-hidden rounded-md">
                <div class="p-6">
                    <h3 class="text-base font-semibold text-ink">{{ __('Details') }}</h3>

                    <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-sm font-medium text-muted">{{ __('Company') }}</dt>
                            <dd class="mt-1 text-sm text-ink">{{ $lead->company ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm font-medium text-muted">{{ __('Status') }}</dt>
                            <dd class="mt-1">
                                <x-lead-status-badge :status="$lead->status" />
                            </dd>
                        </div>
                        <div>
                            <dt class="text-sm font-medium text-muted">{{ __('Email') }}</dt>
                            <dd class="mt-1 text-sm text-ink">{{ $lead->email ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm font-medium text-muted">{{ __('Phone') }}</dt>
                            <dd class="mt-1 text-sm text-ink">{{ $lead->phone ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm font-medium text-muted">{{ __('Source') }}</dt>
                            <dd class="mt-1 text-sm text-ink">{{ $lead->source ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm font-medium text-muted">{{ __('Created') }}</dt>
                            <dd class="mt-1 text-sm text-ink">{{ $lead->created_at->format('M j, Y') }}</dd>
                        </div>
                    </dl>
                </div>
            </div>

            @if ($lead->status !== \App\Enums\LeadStatus::Converted)
                <div class="bg-surface border border-line overflow-hidden rounded-md">
                    <div class="p-6">
                        <h3 class="text-base font-semibold text-ink">{{ __('Convert to Customer') }}</h3>
                        <p class="mt-1 text-sm text-muted">
                            {{ __('Turns this lead into a customer with a primary contact. Optionally start an initial deal.') }}
                        </p>

                        <form method="POST" action="{{ route('leads.convert', $lead) }}" class="mt-4"
                            onsubmit="return confirm('{{ __('Convert this lead to a customer? This cannot be undone.') }}');">
                            @csrf

                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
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
                            </div>

                            <div class="flex items-center justify-end mt-4">
                                <x-primary-button>{{ __('Convert to Customer') }}</x-primary-button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif

        </div>
    </div>
</x-app-layout>
