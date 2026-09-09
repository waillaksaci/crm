<div>
    <x-input-label for="title" value="Title" />
    <x-text-input id="title" name="title" type="text" class="mt-1 block w-full"
        value="{{ old('title', $deal->title ?? '') }}" required autofocus />
    <x-input-error :messages="$errors->get('title')" class="mt-2" />
</div>

<div class="mt-4">
    <x-input-label for="customer_id" value="Customer" />
    @php $customerId = old('customer_id', $deal->customer_id ?? ''); @endphp
    <select id="customer_id" name="customer_id"
        class="mt-1 block w-full border border-field dark:border-field-dark bg-surface dark:bg-surface-dark text-ink dark:text-ink-dark rounded focus:border-primary dark:focus:border-primary-dark focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30">
        <option value="" disabled @selected($customerId === '')>{{ __('Select a customer') }}</option>
        @foreach ($customers as $customer)
            <option value="{{ $customer->id }}" @selected((string) $customerId === (string) $customer->id)>
                {{ $customer->company_name }}
            </option>
        @endforeach
    </select>
    <x-input-error :messages="$errors->get('customer_id')" class="mt-2" />
</div>

<div class="mt-4">
    <x-input-label for="value" value="Value" />
    <x-text-input id="value" name="value" type="number" step="0.01" min="0" class="mt-1 block w-full"
        value="{{ old('value', $deal->value ?? '') }}" required />
    <x-input-error :messages="$errors->get('value')" class="mt-2" />
</div>

<div class="mt-4">
    <x-input-label for="stage" value="Stage" />
    @php
        $stage = \App\Enums\DealStage::tryFrom(
            old('stage', $deal->stage->value ?? \App\Enums\DealStage::Prospecting->value)
        ) ?? \App\Enums\DealStage::Prospecting;
    @endphp
    <select id="stage" name="stage"
        class="mt-1 block w-full border border-field dark:border-field-dark bg-surface dark:bg-surface-dark text-ink dark:text-ink-dark rounded focus:border-primary dark:focus:border-primary-dark focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30">
        @foreach (\App\Enums\DealStage::cases() as $case)
            <option value="{{ $case->value }}" @selected($stage === $case)>{{ $case->label() }}</option>
        @endforeach
    </select>
    <x-input-error :messages="$errors->get('stage')" class="mt-2" />
</div>

<div class="mt-4">
    <x-input-label for="expected_close_date" value="Expected close date" />
    <x-text-input id="expected_close_date" name="expected_close_date" type="date" class="mt-1 block w-full"
        value="{{ old('expected_close_date', optional($deal->expected_close_date ?? null)->format('Y-m-d')) }}" />
    <x-input-error :messages="$errors->get('expected_close_date')" class="mt-2" />
</div>
