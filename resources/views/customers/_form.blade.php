<div>
    <x-input-label for="company_name" value="Company name" />
    <x-text-input id="company_name" name="company_name" type="text" class="mt-1 block w-full"
        value="{{ old('company_name', $customer->company_name ?? '') }}" required autofocus />
    <x-input-error :messages="$errors->get('company_name')" class="mt-2" />
</div>

<div class="mt-4">
    <x-input-label for="email" value="Email" />
    <x-text-input id="email" name="email" type="email" class="mt-1 block w-full"
        value="{{ old('email', $customer->email ?? '') }}" />
    <x-input-error :messages="$errors->get('email')" class="mt-2" />
</div>

<div class="mt-4">
    <x-input-label for="phone" value="Phone" />
    <x-text-input id="phone" name="phone" type="text" class="mt-1 block w-full"
        value="{{ old('phone', $customer->phone ?? '') }}" />
    <x-input-error :messages="$errors->get('phone')" class="mt-2" />
</div>

<div class="mt-4">
    <x-input-label for="website" value="Website" />
    <x-text-input id="website" name="website" type="url" class="mt-1 block w-full"
        value="{{ old('website', $customer->website ?? '') }}" placeholder="https://" />
    <x-input-error :messages="$errors->get('website')" class="mt-2" />
</div>

<div class="mt-4">
    <x-input-label for="industry" value="Industry" />
    <x-text-input id="industry" name="industry" type="text" class="mt-1 block w-full"
        value="{{ old('industry', $customer->industry ?? '') }}" />
    <x-input-error :messages="$errors->get('industry')" class="mt-2" />
</div>

<div class="mt-4">
    <x-input-label for="address" value="Address" />
    <textarea id="address" name="address" rows="3"
        class="mt-1 block w-full border border-field dark:border-field-dark bg-surface dark:bg-surface-dark text-ink dark:text-ink-dark rounded focus:border-primary dark:focus:border-primary-dark focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30">{{ old('address', $customer->address ?? '') }}</textarea>
    <x-input-error :messages="$errors->get('address')" class="mt-2" />
</div>

<div class="mt-4">
    <x-input-label for="status" value="Status" />
    @php
        $status = \App\Enums\CustomerStatus::tryFrom(
            old('status', $customer->status->value ?? \App\Enums\CustomerStatus::Active->value)
        ) ?? \App\Enums\CustomerStatus::Active;
    @endphp
    <select id="status" name="status"
        class="mt-1 block w-full border border-field dark:border-field-dark bg-surface dark:bg-surface-dark text-ink dark:text-ink-dark rounded focus:border-primary dark:focus:border-primary-dark focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30">
        @foreach (\App\Enums\CustomerStatus::cases() as $case)
            <option value="{{ $case->value }}" @selected($status === $case)>{{ $case->label() }}</option>
        @endforeach
    </select>
    <x-input-error :messages="$errors->get('status')" class="mt-2" />
</div>
