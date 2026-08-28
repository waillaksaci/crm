<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ __('Pipeline') }}
            </h2>

            <div class="flex items-center gap-4">
                <a href="{{ route('deals.index') }}" class="text-sm text-gray-600 hover:text-gray-900">
                    {{ __('View list') }}
                </a>

                <a href="{{ route('deals.create') }}">
                    <x-primary-button>{{ __('New Deal') }}</x-primary-button>
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="overflow-x-auto pb-4">
                <div class="flex gap-4 min-w-max">
                    @foreach ($board as $stage => $data)
                        <div class="w-72 shrink-0 bg-gray-50 rounded-lg border border-gray-200">
                            <div class="p-4 border-b border-gray-200">
                                <div class="flex items-center justify-between">
                                    <x-deal-stage-badge :stage="$stage" />
                                    <span class="text-xs text-gray-500">{{ $data['count'] }}</span>
                                </div>
                                <p class="mt-1 text-sm font-semibold text-gray-900">
                                    ${{ number_format($data['total'], 2) }}
                                </p>
                            </div>

                            <div class="p-3 space-y-3 max-h-[70vh] overflow-y-auto">
                                @forelse ($data['deals'] as $deal)
                                    <a href="{{ route('deals.show', $deal) }}"
                                        class="block bg-white rounded-md border border-gray-200 p-3 shadow-sm hover:shadow-md transition">
                                        <p class="text-sm font-medium text-gray-900">{{ $deal->title }}</p>
                                        <p class="mt-1 text-xs text-gray-500">{{ $deal->customer->company_name }}</p>
                                        <p class="mt-1 text-sm font-semibold text-gray-900">${{ number_format($deal->value, 2) }}</p>
                                    </a>
                                @empty
                                    <p class="text-xs text-gray-400 text-center py-4">{{ __('No deals') }}</p>
                                @endforelse
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
