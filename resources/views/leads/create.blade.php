<x-app-layout>
    <x-slot name="header">
        <h2 class="text-2xl font-semibold tracking-tight text-ink">
            {{ __('New Lead') }}
        </h2>
    </x-slot>

    <div class="pb-16">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-surface border border-line overflow-hidden rounded-md">
                <div class="p-6">
                    <form method="POST" action="{{ route('leads.store') }}">
                        @csrf

                        @include('leads._form')

                        <div class="flex items-center justify-end mt-6 gap-4">
                            <a href="{{ route('leads.index') }}" class="text-sm text-muted hover:text-ink">
                                {{ __('Cancel') }}
                            </a>
                            <x-primary-button>{{ __('Create Lead') }}</x-primary-button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
