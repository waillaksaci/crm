<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="flex items-baseline gap-3">
                <h2 class="text-2xl font-semibold tracking-tight text-ink">
                    {{ __('Leads') }}
                </h2>

                <span class="text-sm text-muted">{{ number_format($leads->total()) }}</span>
            </div>

            <a href="{{ route('leads.create') }}">
                <x-primary-button>{{ __('New Lead') }}</x-primary-button>
            </a>
        </div>
    </x-slot>

    <div class="pb-16">
        <div>
            <div class="bg-surface border border-line overflow-hidden rounded-md">

                <div class="px-6 py-4 border-b border-divider flex flex-wrap items-center gap-2">
                    @php
                        $filters = collect([['value' => null, 'label' => 'All']])->concat(
                            collect(\App\Enums\LeadStatus::cases())->map(fn ($case) => [
                                'value' => $case,
                                'label' => $case->label(),
                            ])
                        );
                    @endphp
                    @foreach ($filters as $filter)
                        <a href="{{ route('leads.index', $filter['value'] ? ['status' => $filter['value']->value] : []) }}"
                            @class([
                                'px-2.5 py-1 rounded text-sm',
                                'bg-ink text-white font-medium' => $status === $filter['value'],
                                'text-muted hover:bg-divider hover:text-ink' => $status !== $filter['value'],
                            ])>
                            {{ __($filter['label']) }}
                        </a>
                    @endforeach
                </div>

                @if ($leads->isEmpty())
                    <div class="px-6 py-16 text-center">
                        <p class="text-sm text-muted">{{ __('No leads found.') }}</p>
                        <a href="{{ route('leads.create') }}" class="mt-3 inline-block text-sm font-medium text-ink underline hover:no-underline">
                            {{ __('New lead') }}
                        </a>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-divider">
                            <thead>
                                <tr>
                                    <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Name') }}</th>
                                    <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Company') }}</th>
                                    <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Email') }}</th>
                                    <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Phone') }}</th>
                                    <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Source') }}</th>
                                    <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Status') }}</th>
                                    <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Created') }}</th>
                                    <th scope="col" class="px-6 py-2 text-end text-xs font-medium text-muted">{{ __('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-divider">
                                @foreach ($leads as $lead)
                                    <tr @class(['bg-badge-green/5' => $lead->status === \App\Enums\LeadStatus::Converted, 'hover:bg-canvas' => $lead->status !== \App\Enums\LeadStatus::Converted])>
                                        <td class="px-6 py-2 whitespace-nowrap text-sm font-medium">
                                            <a href="{{ route('leads.show', $lead) }}" class="font-medium text-ink hover:underline">
                                                {{ $lead->name }}
                                            </a>
                                        </td>
                                        <td class="px-6 py-2 whitespace-nowrap text-sm text-muted">{{ $lead->company ?? '—' }}</td>
                                        <td class="px-6 py-2 whitespace-nowrap text-sm text-muted">{{ $lead->email ?? '—' }}</td>
                                        <td class="px-6 py-2 whitespace-nowrap text-sm text-muted">{{ $lead->phone ?? '—' }}</td>
                                        <td class="px-6 py-2 whitespace-nowrap text-sm text-muted">{{ $lead->source ?? '—' }}</td>
                                        <td class="px-6 py-2 whitespace-nowrap">
                                            <x-lead-status-badge :status="$lead->status" />
                                            @if ($lead->status === \App\Enums\LeadStatus::Converted && $lead->customer)
                                                <a href="{{ route('customers.show', $lead->customer) }}" class="ms-2 text-xs font-medium text-ink underline hover:no-underline">
                                                    {{ __('View customer') }}
                                                </a>
                                            @endif
                                        </td>
                                        <td class="px-6 py-2 whitespace-nowrap text-sm text-muted">{{ $lead->created_at->format('M j, Y') }}</td>
                                        <td class="px-6 py-2 whitespace-nowrap text-sm text-end">
                                            @if ($lead->status !== \App\Enums\LeadStatus::Converted)
                                                <a href="{{ route('leads.edit', $lead) }}" class="font-medium text-ink hover:underline">
                                                    {{ __('Edit') }}
                                                </a>
                                                <form method="POST" action="{{ route('leads.destroy', $lead) }}"
                                                    class="inline"
                                                    onsubmit="return confirm('{{ __('Delete this lead? This cannot be undone.') }}');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="ms-3 text-badge-red hover:underline">
                                                        {{ __('Delete') }}
                                                    </button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="px-6 py-4 border-t border-divider">
                        {{ $leads->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
