<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="text-2xl font-semibold tracking-tight text-ink dark:text-ink-dark">
                {{ __('Pipeline') }}
            </h2>

            <div class="flex items-center gap-4">
                <a href="{{ route('deals.index') }}" class="text-sm text-muted dark:text-muted-dark hover:text-ink dark:hover:text-ink-dark">
                    {{ __('View list') }}
                </a>

                <a href="{{ route('deals.create') }}">
                    <x-primary-button>{{ __('New Deal') }}</x-primary-button>
                </a>
            </div>
        </div>
    </x-slot>

    <div class="pb-16">
        <div>
            <div class="overflow-x-auto pb-4">
                <div class="flex gap-4 min-w-max">
                    @foreach ($board as $data)
                        <div class="w-72 shrink-0 bg-surface dark:bg-surface-dark rounded-md border border-line dark:border-line-dark">
                            <div class="p-4 border-b border-line dark:border-line-dark">
                                <div class="flex items-center justify-between">
                                    <x-deal-stage-badge :stage="$data['stage']" />
                                    <span class="text-xs text-muted dark:text-muted-dark tabular-nums">{{ $data['count'] }}</span>
                                </div>
                                <p class="mt-1 text-sm font-semibold text-ink dark:text-ink-dark tabular-nums">
                                    ${{ number_format($data['total'], 2) }}
                                </p>
                            </div>

                            <div class="p-3 space-y-3 max-h-[70vh] overflow-y-auto">
                                @forelse ($data['deals'] as $deal)
                                    <a href="{{ route('deals.show', $deal) }}"
                                        class="block bg-surface dark:bg-surface-dark rounded-md border border-line dark:border-line-dark p-3 hover:bg-canvas dark:hover:bg-canvas-dark transition">
                                        <div class="flex items-start gap-2">
                                            <x-deal-health-dot :deal="$deal" class="mt-1.5 shrink-0" />
                                            <p class="text-sm font-medium text-ink dark:text-ink-dark">{{ $deal->title }}</p>
                                        </div>
                                        <p class="mt-1 text-xs text-muted dark:text-muted-dark">{{ $deal->customer->company_name }}</p>
                                        <p class="mt-1 text-sm font-semibold text-ink dark:text-ink-dark tabular-nums">${{ number_format($deal->value, 2) }}</p>
                                    </a>
                                @empty
                                    <p class="text-xs text-muted dark:text-muted-dark text-center py-4">{{ __('No deals') }}</p>
                                @endforelse
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
