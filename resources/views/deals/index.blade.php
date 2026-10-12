<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="flex items-baseline gap-3">
                <h2 class="text-2xl font-semibold tracking-tight text-ink dark:text-ink-dark">
                    {{ __('Deals') }}
                </h2>

                <span class="text-sm text-muted dark:text-muted-dark">{{ number_format($deals->total()) }}</span>
            </div>

            <div class="flex items-center gap-4">
                <a href="{{ route('deals.pipeline') }}" class="text-sm text-muted dark:text-muted-dark hover:text-ink dark:hover:text-ink-dark">
                    {{ __('View Pipeline') }}
                </a>

                <a href="{{ route('deals.export', request()->query()) }}"
                    class="text-sm text-muted dark:text-muted-dark hover:text-ink dark:hover:text-ink-dark">
                    {{ __('Export CSV') }}
                </a>

                <a href="{{ route('deals.create') }}">
                    <x-primary-button>{{ __('New Deal') }}</x-primary-button>
                </a>
            </div>
        </div>
    </x-slot>

    <div class="pb-16">
        <div>
            <div class="bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none overflow-hidden rounded-md">

                <form method="GET" action="{{ route('deals.index') }}"
                    class="px-6 py-4 border-b border-line dark:border-line-dark flex flex-wrap items-end gap-4">
                    <div>
                        <x-input-label for="stage" value="Stage" />
                        <select id="stage" name="stage"
                            class="mt-1 block border border-field dark:border-field-dark bg-surface dark:bg-surface-dark text-ink dark:text-ink-dark rounded focus:border-primary dark:focus:border-primary-dark focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30 text-sm">
                            <option value="">{{ __('All stages') }}</option>
                            @foreach (\App\Enums\DealStage::cases() as $case)
                                <option value="{{ $case->value }}" @selected($stage === $case)>{{ $case->label() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <x-input-label for="customer" value="Customer" />
                        <select id="customer" name="customer"
                            class="mt-1 block border border-field dark:border-field-dark bg-surface dark:bg-surface-dark text-ink dark:text-ink-dark rounded focus:border-primary dark:focus:border-primary-dark focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30 text-sm">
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
                        <a href="{{ route('deals.index') }}" class="text-sm text-muted dark:text-muted-dark hover:text-ink dark:hover:text-ink-dark">
                            {{ __('Clear filters') }}
                        </a>
                    @endif
                </form>

                @if ($deals->isEmpty())
                    <div class="px-6 py-16 text-center">
                        <p class="text-sm text-muted dark:text-muted-dark">{{ __('No deals found.') }}</p>
                        <a href="{{ route('deals.create') }}" class="mt-3 inline-block text-sm font-medium text-primary-strong dark:text-primary-dark-strong underline hover:no-underline">
                            {{ __('New deal') }}
                        </a>
                    </div>
                @else
                    <x-bulk-actions :action="route('deals.bulk')" noun="deals" id="bulk-deals">
                        <x-slot name="actions">
                            <select name="stage" form="bulk-deals" aria-label="{{ __('Stage') }}"
                                class="border border-field dark:border-field-dark bg-surface dark:bg-surface-dark text-ink dark:text-ink-dark rounded text-sm py-1 focus:border-primary dark:focus:border-primary-dark focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30">
                                @foreach (\App\Enums\DealStage::cases() as $case)
                                    <option value="{{ $case->value }}">{{ $case->label() }}</option>
                                @endforeach
                            </select>

                            <x-bulk-action-button form="bulk-deals" action="stage">{{ __('Move to stage') }}</x-bulk-action-button>

                            <x-bulk-action-button form="bulk-deals" action="delete" noun="deals"
                                confirm="{{ __('Delete :count :noun? This cannot be undone.') }}"
                                class="text-error dark:text-error-dark">{{ __('Delete') }}</x-bulk-action-button>
                        </x-slot>

                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-line dark:divide-line-dark">
                                <thead>
                                    <tr>
                                        <th scope="col" class="px-6 py-2 w-8"><x-bulk-checkbox all form="bulk-deals" /></th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Title') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Customer') }}</th>
                                        <th scope="col" class="px-6 py-2 text-end text-xs font-medium text-muted dark:text-muted-dark">{{ __('Value') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Stage') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Expected close') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-line dark:divide-line-dark">
                                    @foreach ($deals as $deal)
                                        <tr class="hover:bg-canvas dark:hover:bg-canvas-dark">
                                            <td class="px-6 py-2 w-8"><x-bulk-checkbox :id="$deal->id" form="bulk-deals" /></td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm font-medium">
                                                <span class="inline-flex items-center gap-2">
                                                    <x-deal-health-dot :deal="$deal" />
                                                    <a href="{{ route('deals.show', $deal) }}" class="font-medium text-primary-strong dark:text-primary-dark-strong hover:underline">
                                                        {{ $deal->title }}
                                                    </a>
                                                </span>
                                            </td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark">
                                                <a href="{{ route('customers.show', $deal->customer) }}" class="font-medium text-primary-strong dark:text-primary-dark-strong hover:underline">
                                                    {{ $deal->customer->company_name }}
                                                </a>
                                            </td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-ink dark:text-ink-dark text-end tabular-nums">${{ number_format($deal->value, 2) }}</td>
                                            <td class="px-6 py-2 whitespace-nowrap">
                                                <x-deal-stage-badge :stage="$deal->stage" />
                                            </td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark">
                                                {{ $deal->expected_close_date?->format('M j, Y') ?? '—' }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </x-bulk-actions>

                    @if ($deals->hasPages())
                        <div class="px-6 py-4 border-t border-line dark:border-line-dark">
                            {{ $deals->links() }}
                        </div>
                    @endif
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
