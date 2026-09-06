<x-app-layout>
    <x-slot name="header">
        <h2 class="text-2xl font-semibold tracking-tight text-ink dark:text-ink-dark">
            {{ __('Profile') }}
        </h2>
    </x-slot>

    <div class="pb-16">
        <div class="space-y-6">
            <div class="p-4 sm:p-8 bg-surface dark:bg-elevated-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none rounded-md">
                <div class="max-w-xl">
                    @include('profile.partials.update-profile-information-form')
                </div>
            </div>

            <div class="p-4 sm:p-8 bg-surface dark:bg-elevated-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none rounded-md">
                <div class="max-w-xl">
                    @include('profile.partials.update-password-form')
                </div>
            </div>

            <div class="p-4 sm:p-8 bg-surface dark:bg-elevated-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none rounded-md">
                <div class="max-w-xl">
                    @include('profile.partials.delete-user-form')
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
