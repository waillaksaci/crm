<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="flex items-baseline gap-3">
                <h2 class="text-2xl font-semibold tracking-tight text-ink dark:text-ink-dark">
                    {{ __('Leads') }}
                </h2>

                <span class="text-sm text-muted dark:text-muted-dark">{{ number_format($leads->total()) }}</span>
            </div>

            <div class="flex items-center gap-4">
                <a href="{{ route('leads.export', request()->query()) }}"
                    class="text-sm text-muted dark:text-muted-dark hover:text-ink dark:hover:text-ink-dark">
                    {{ __('Export CSV') }}
                </a>

                <a href="{{ route('leads.create') }}">
                    <x-primary-button>{{ __('New Lead') }}</x-primary-button>
                </a>
            </div>
        </div>
    </x-slot>

    <div class="pb-16">
        <div>
            <div class="bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none overflow-hidden rounded-md">

                <div class="px-6 py-4 border-b border-line dark:border-line-dark flex flex-wrap items-center gap-2">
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
                                'bg-primary dark:bg-primary-dark text-white dark:text-ink font-medium' => $status === $filter['value'],
                                'text-muted dark:text-muted-dark hover:bg-canvas dark:hover:bg-line-dark hover:text-ink dark:hover:text-ink-dark' => $status !== $filter['value'],
                            ])>
                            {{ __($filter['label']) }}
                        </a>
                    @endforeach
                </div>

                @if ($leads->isEmpty())
                    <div class="px-6 py-16 text-center">
                        <p class="text-sm text-muted dark:text-muted-dark">{{ __('No leads found.') }}</p>
                        <a href="{{ route('leads.create') }}" class="mt-3 inline-block text-sm font-medium text-primary-strong dark:text-primary-dark-strong underline hover:no-underline">
                            {{ __('New lead') }}
                        </a>
                    </div>
                @else
                    <x-bulk-actions :action="route('leads.bulk')" noun="leads" id="bulk-leads">
                        <x-slot name="actions">
                            <x-bulk-action-button form="bulk-leads" action="contacted">{{ __('Mark contacted') }}</x-bulk-action-button>
                            <x-bulk-action-button form="bulk-leads" action="qualified">{{ __('Mark qualified') }}</x-bulk-action-button>
                            <x-bulk-action-button form="bulk-leads" action="unqualified">{{ __('Mark unqualified') }}</x-bulk-action-button>
                            <x-bulk-action-button form="bulk-leads" action="delete" noun="leads"
                                confirm="{{ __('Delete :count :noun? This cannot be undone.') }}"
                                class="text-error dark:text-error-dark">{{ __('Delete') }}</x-bulk-action-button>
                        </x-slot>

                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-line dark:divide-line-dark">
                                <thead>
                                    <tr>
                                        <th scope="col" class="px-6 py-2 w-8"><x-bulk-checkbox all form="bulk-leads" /></th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Name') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Company') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Email') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Phone') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Source') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Status') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Created') }}</th>
                                        <th scope="col" class="px-6 py-2 text-end text-xs font-medium text-muted dark:text-muted-dark">{{ __('Actions') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-line dark:divide-line-dark">
                                    @foreach ($leads as $lead)
                                        <tr @class(['bg-badge-success-tint/60 dark:bg-badge-dark-success-tint/60' => $lead->status === \App\Enums\LeadStatus::Converted, 'hover:bg-canvas dark:hover:bg-canvas-dark' => $lead->status !== \App\Enums\LeadStatus::Converted])>
                                            <td class="px-6 py-2 w-8"><x-bulk-checkbox :id="$lead->id" form="bulk-leads" /></td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm font-medium">
                                                <a href="{{ route('leads.show', $lead) }}" class="font-medium text-primary-strong dark:text-primary-dark-strong hover:underline">
                                                    {{ $lead->name }}
                                                </a>
                                            </td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark">{{ $lead->company ?? '—' }}</td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark">{{ $lead->email ?? '—' }}</td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark">{{ $lead->phone ?? '—' }}</td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark">{{ $lead->source ?? '—' }}</td>
                                            <td class="px-6 py-2 whitespace-nowrap">
                                                <x-lead-status-badge :status="$lead->status" />
                                                @if ($lead->status === \App\Enums\LeadStatus::Converted && $lead->customer)
                                                    <a href="{{ route('customers.show', $lead->customer) }}" class="ms-2 text-xs font-medium text-primary-strong dark:text-primary-dark-strong underline hover:no-underline">
                                                        {{ __('View customer') }}
                                                    </a>
                                                @endif
                                            </td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark">{{ $lead->created_at->format('M j, Y') }}</td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-end">
                                                @if ($lead->status !== \App\Enums\LeadStatus::Converted)
                                                    <a href="{{ route('leads.edit', $lead) }}" class="font-medium text-primary-strong dark:text-primary-dark-strong hover:underline">
                                                        {{ __('Edit') }}
                                                    </a>
                                                    <form method="POST" action="{{ route('leads.destroy', $lead) }}"
                                                        class="inline"
                                                        onsubmit="return confirm('{{ __('Delete this lead? This cannot be undone.') }}');">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="ms-3 text-error dark:text-error-dark hover:underline">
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
                    </x-bulk-actions>

                    @if ($leads->hasPages())
                        <div class="px-6 py-4 border-t border-line dark:border-line-dark">
                            {{ $leads->links() }}
                        </div>
                    @endif
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
