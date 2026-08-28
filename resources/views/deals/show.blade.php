<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ $deal->title }}
            </h2>

            <div class="flex items-center gap-4">
                <a href="{{ route('deals.index') }}" class="text-sm text-gray-600 hover:text-gray-900">
                    {{ __('Back to deals') }}
                </a>

                <a href="{{ route('deals.edit', $deal) }}">
                    <x-secondary-button type="button">{{ __('Edit') }}</x-secondary-button>
                </a>

                <form method="POST" action="{{ route('deals.destroy', $deal) }}"
                    onsubmit="return confirm('{{ __('Delete this deal? This cannot be undone.') }}');">
                    @csrf
                    @method('DELETE')
                    <x-danger-button type="submit">{{ __('Delete') }}</x-danger-button>
                </form>
            </div>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8 space-y-6">

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    <h3 class="text-lg font-medium text-gray-900">{{ __('Details') }}</h3>

                    <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-sm font-medium text-gray-500">{{ __('Customer') }}</dt>
                            <dd class="mt-1 text-sm text-gray-900">
                                <a href="{{ route('customers.show', $deal->customer) }}" class="text-indigo-600 hover:text-indigo-900">
                                    {{ $deal->customer->company_name }}
                                </a>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-sm font-medium text-gray-500">{{ __('Value') }}</dt>
                            <dd class="mt-1 text-sm text-gray-900">${{ number_format($deal->value, 2) }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm font-medium text-gray-500">{{ __('Stage') }}</dt>
                            <dd class="mt-1">
                                <x-deal-stage-badge :stage="$deal->stage" />
                            </dd>
                        </div>
                        <div>
                            <dt class="text-sm font-medium text-gray-500">{{ __('Expected close') }}</dt>
                            <dd class="mt-1 text-sm text-gray-900">
                                {{ $deal->expected_close_date?->format('M j, Y') ?? '—' }}
                            </dd>
                        </div>
                    </dl>
                </div>
            </div>

            @unless ($deal->stage->isClosed())
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6 text-gray-900">
                        <h3 class="text-lg font-medium text-gray-900">{{ __('Change Stage') }}</h3>

                        <form method="POST" action="{{ route('deals.stage', $deal) }}" class="mt-4 flex items-end gap-4">
                            @csrf
                            @method('PATCH')

                            <div class="flex-1 max-w-xs">
                                <x-input-label for="stage" value="Stage" />
                                <select id="stage" name="stage"
                                    class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                                    @foreach (\App\Enums\DealStage::cases() as $case)
                                        <option value="{{ $case->value }}" @selected($deal->stage === $case)>{{ $case->label() }}</option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('stage')" class="mt-2" />
                            </div>

                            <x-primary-button>{{ __('Update Stage') }}</x-primary-button>
                        </form>
                    </div>
                </div>
            @endunless

        </div>
    </div>
</x-app-layout>
