<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="text-2xl font-semibold tracking-tight text-ink">
                {{ __('Pipeline') }}
            </h2>

            <div class="flex items-center gap-4">
                <a href="{{ route('deals.index') }}" class="text-sm text-muted hover:text-ink">
                    {{ __('View list') }}
                </a>

                <a href="{{ route('deals.create') }}">
                    <x-primary-button>{{ __('New Deal') }}</x-primary-button>
                </a>
            </div>
        </div>
    </x-slot>

    <div class="pb-16">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="overflow-x-auto pb-4">
                <div class="flex gap-4 min-w-max">
                    @foreach ($board as $data)
                        <div class="w-72 shrink-0 bg-surface rounded-md border border-line">
                            <div class="p-4 border-b border-divider">
                                <div class="flex items-center justify-between">
                                    <x-deal-stage-badge :stage="$data['stage']" />
                                    <span class="text-xs text-muted">{{ $data['count'] }}</span>
                                </div>
                                <p class="mt-1 text-sm font-semibold text-ink">
                                    ${{ number_format($data['total'], 2) }}
                                </p>
                            </div>

                            <div class="p-3 space-y-3 max-h-[70vh] overflow-y-auto">
                                @forelse ($data['deals'] as $deal)
                                    <a href="{{ route('deals.show', $deal) }}"
                                        class="block bg-surface rounded-md border border-line p-3 hover:bg-canvas transition">
                                        <p class="text-sm font-medium text-ink">{{ $deal->title }}</p>
                                        <p class="mt-1 text-xs text-muted">{{ $deal->customer->company_name }}</p>
                                        <p class="mt-1 text-sm font-semibold text-ink">${{ number_format($deal->value, 2) }}</p>
                                    </a>
                                @empty
                                    <p class="text-xs text-muted text-center py-4">{{ __('No deals') }}</p>
                                @endforelse
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
