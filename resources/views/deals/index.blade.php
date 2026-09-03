<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="flex items-baseline gap-3">
                <h2 class="text-2xl font-semibold tracking-tight text-ink">
                    {{ __('Deals') }}
                </h2>

                <span class="text-sm text-muted">{{ number_format($deals->total()) }}</span>
            </div>

            <div class="flex items-center gap-4">
                <a href="{{ route('deals.pipeline') }}" class="text-sm text-muted hover:text-ink">
                    {{ __('View Pipeline') }}
                </a>

                <a href="{{ route('deals.create') }}">
                    <x-primary-button>{{ __('New Deal') }}</x-primary-button>
                </a>
            </div>
        </div>
    </x-slot>

    <div class="pb-16">
        <div>
            <div class="bg-surface border border-line overflow-hidden rounded-md">

                <form method="GET" action="{{ route('deals.index') }}"
                    class="px-6 py-4 border-b border-divider flex flex-wrap items-end gap-4">
                    <div>
                        <x-input-label for="stage" value="Stage" />
                        <select id="stage" name="stage"
                            class="mt-1 block border border-line bg-surface text-ink rounded focus:border-ink focus:ring-1 focus:ring-ink/20 text-sm">
                            <option value="">{{ __('All stages') }}</option>
                            @foreach (\App\Enums\DealStage::cases() as $case)
                                <option value="{{ $case->value }}" @selected($stage === $case)>{{ $case->label() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <x-input-label for="customer" value="Customer" />
                        <select id="customer" name="customer"
                            class="mt-1 block border border-line bg-surface text-ink rounded focus:border-ink focus:ring-1 focus:ring-ink/20 text-sm">
                            <option value="">{{ __('All customers') }}</option>
                            @foreach ($customers as $customer)
                                <option value="{{ $customer->id }}" @selected((string) $customerId === (string) $customer->id)>
                                    {{ $customer->company_name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <x-secondary-button type="submit">{{ __('Filter') }}</x-secondary-button>

                    @if ($stage || $customerId)
                        <a href="{{ route('deals.index') }}" class="text-sm text-muted hover:text-ink">
                            {{ __('Clear filters') }}
                        </a>
                    @endif
                </form>

                @if ($deals->isEmpty())
                    <div class="px-6 py-16 text-center">
                        <p class="text-sm text-muted">{{ __('No deals found.') }}</p>
                        <a href="{{ route('deals.create') }}" class="mt-3 inline-block text-sm font-medium text-ink underline hover:no-underline">
                            {{ __('New deal') }}
                        </a>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-divider">
                            <thead>
                                <tr>
                                    <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Title') }}</th>
                                    <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Customer') }}</th>
                                    <th scope="col" class="px-6 py-2 text-end text-xs font-medium text-muted">{{ __('Value') }}</th>
                                    <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Stage') }}</th>
                                    <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Expected close') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-divider">
                                @foreach ($deals as $deal)
                                    <tr class="hover:bg-canvas">
                                        <td class="px-6 py-2 whitespace-nowrap text-sm font-medium">
                                            <a href="{{ route('deals.show', $deal) }}" class="font-medium text-ink hover:underline">
                                                {{ $deal->title }}
                                            </a>
                                        </td>
                                        <td class="px-6 py-2 whitespace-nowrap text-sm text-muted">
                                            <a href="{{ route('customers.show', $deal->customer) }}" class="font-medium text-ink hover:underline">
                                                {{ $deal->customer->company_name }}
                                            </a>
                                        </td>
                                        <td class="px-6 py-2 whitespace-nowrap text-sm text-ink text-end">${{ number_format($deal->value, 2) }}</td>
                                        <td class="px-6 py-2 whitespace-nowrap">
                                            <x-deal-stage-badge :stage="$deal->stage" />
                                        </td>
                                        <td class="px-6 py-2 whitespace-nowrap text-sm text-muted">
                                            {{ $deal->expected_close_date?->format('M j, Y') ?? '—' }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="px-6 py-4 border-t border-divider">
                        {{ $deals->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
