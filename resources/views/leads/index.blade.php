<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ __('Leads') }}
            </h2>

            <a href="{{ route('leads.create') }}">
                <x-primary-button>{{ __('New Lead') }}</x-primary-button>
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">

                <div class="px-6 py-4 border-b border-gray-200 flex flex-wrap items-center gap-2">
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
                                'px-3 py-1 rounded-full text-sm font-medium',
                                'bg-gray-800 text-white' => $status === $filter['value'],
                                'bg-gray-100 text-gray-700 hover:bg-gray-200' => $status !== $filter['value'],
                            ])>
                            {{ __($filter['label']) }}
                        </a>
                    @endforeach
                </div>

                @if ($leads->isEmpty())
                    <div class="p-6 text-center">
                        <p class="text-sm text-gray-500">
                            {{ __('No leads found.') }}
                        </p>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th scope="col" class="px-6 py-3 text-start text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('Name') }}</th>
                                    <th scope="col" class="px-6 py-3 text-start text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('Company') }}</th>
                                    <th scope="col" class="px-6 py-3 text-start text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('Email') }}</th>
                                    <th scope="col" class="px-6 py-3 text-start text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('Phone') }}</th>
                                    <th scope="col" class="px-6 py-3 text-start text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('Source') }}</th>
                                    <th scope="col" class="px-6 py-3 text-start text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('Status') }}</th>
                                    <th scope="col" class="px-6 py-3 text-start text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('Created') }}</th>
                                    <th scope="col" class="px-6 py-3 text-end text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                @foreach ($leads as $lead)
                                    <tr @class(['bg-green-50/60' => $lead->status === \App\Enums\LeadStatus::Converted, 'hover:bg-gray-50' => $lead->status !== \App\Enums\LeadStatus::Converted])>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                            <a href="{{ route('leads.show', $lead) }}" class="text-indigo-600 hover:text-indigo-900">
                                                {{ $lead->name }}
                                            </a>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $lead->company ?? '—' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $lead->email ?? '—' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $lead->phone ?? '—' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $lead->source ?? '—' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <x-lead-status-badge :status="$lead->status" />
                                            @if ($lead->status === \App\Enums\LeadStatus::Converted && $lead->customer)
                                                <a href="{{ route('customers.show', $lead->customer) }}" class="ms-2 text-xs text-indigo-600 hover:text-indigo-900 underline">
                                                    {{ __('View customer') }}
                                                </a>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $lead->created_at->format('M j, Y') }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-end">
                                            @if ($lead->status !== \App\Enums\LeadStatus::Converted)
                                                <a href="{{ route('leads.edit', $lead) }}" class="text-indigo-600 hover:text-indigo-900">
                                                    {{ __('Edit') }}
                                                </a>
                                                <form method="POST" action="{{ route('leads.destroy', $lead) }}"
                                                    class="inline"
                                                    onsubmit="return confirm('{{ __('Delete this lead? This cannot be undone.') }}');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="ms-3 text-red-600 hover:text-red-900">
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

                    <div class="px-6 py-4 border-t border-gray-200">
                        {{ $leads->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
