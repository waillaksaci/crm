<x-app-layout>
    <x-slot name="header">
        <h2 class="text-2xl font-semibold tracking-tight text-ink dark:text-ink-dark">
            {{ __('Edit Lead') }}
        </h2>
    </x-slot>

    <div class="pb-16">
        <div class="max-w-3xl">
            <div class="bg-surface dark:bg-elevated-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none overflow-hidden rounded-md">
                <div class="p-6">
                    <form method="POST" action="{{ route('leads.update', $lead) }}">
                        @csrf
                        @method('PUT')

                        @include('leads._form')

                        <div class="flex items-center justify-end mt-6 gap-4">
                            <a href="{{ route('leads.show', $lead) }}" class="text-sm text-muted dark:text-muted-dark hover:text-ink dark:hover:text-ink-dark">
                                {{ __('Cancel') }}
                            </a>
                            <x-primary-button>{{ __('Save Changes') }}</x-primary-button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
