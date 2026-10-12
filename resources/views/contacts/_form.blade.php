<div>
    <x-input-label for="first_name" value="First name" />
    <x-text-input id="first_name" name="first_name" type="text" class="mt-1 block w-full"
        value="{{ old('first_name', $contact->first_name ?? '') }}" required autofocus />
    <x-input-error :messages="$errors->get('first_name')" class="mt-2" />
</div>

<div class="mt-4">
    <x-input-label for="last_name" value="Last name" />
    <x-text-input id="last_name" name="last_name" type="text" class="mt-1 block w-full"
        value="{{ old('last_name', $contact->last_name ?? '') }}" required />
    <x-input-error :messages="$errors->get('last_name')" class="mt-2" />
</div>

<div class="mt-4">
    <x-input-label for="email" value="Email" />
    <x-text-input id="email" name="email" type="email" class="mt-1 block w-full"
        value="{{ old('email', $contact->email ?? '') }}" />
    <x-input-error :messages="$errors->get('email')" class="mt-2" />
</div>

<div class="mt-4">
    <x-input-label for="phone" value="Phone" />
    <x-text-input id="phone" name="phone" type="text" class="mt-1 block w-full"
        value="{{ old('phone', $contact->phone ?? '') }}" />
    <x-input-error :messages="$errors->get('phone')" class="mt-2" />
</div>

<div class="mt-4">
    <x-input-label for="job_title" value="Job title" />
    <x-text-input id="job_title" name="job_title" type="text" class="mt-1 block w-full"
        value="{{ old('job_title', $contact->job_title ?? '') }}" />
    <x-input-error :messages="$errors->get('job_title')" class="mt-2" />
</div>

<div class="mt-4">
    <label for="is_primary" class="inline-flex items-center">
        <input id="is_primary" name="is_primary" type="checkbox" value="1"
            class="rounded border-field dark:border-field-dark text-primary-strong dark:text-primary-dark-strong shadow-none focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30"
            @checked(old('is_primary', $contact->is_primary ?? false))>
        <span class="ms-2 text-sm text-muted dark:text-muted-dark">{{ __('Primary contact') }}</span>
    </label>
    <x-input-error :messages="$errors->get('is_primary')" class="mt-2" />
</div>
