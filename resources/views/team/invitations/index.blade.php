@php
    $badges = [
        'pending' => 'bg-badge-success-tint text-badge-success-text dark:bg-badge-dark-success-tint dark:text-badge-dark-success-text',
        'used' => 'bg-badge-neutral-tint text-badge-neutral-text dark:bg-badge-dark-neutral-tint dark:text-badge-dark-neutral-text',
        'revoked' => 'bg-badge-error-tint text-badge-error-text dark:bg-badge-dark-error-tint dark:text-badge-dark-error-text',
        'expired' => 'bg-badge-warning-tint text-badge-warning-text dark:bg-badge-dark-warning-tint dark:text-badge-dark-warning-text',
    ];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex items-baseline gap-3">
            <h2 class="text-2xl font-semibold tracking-tight text-ink dark:text-ink-dark">
                {{ __('Team invitations') }}
            </h2>

            <span class="text-sm text-muted dark:text-muted-dark">{{ number_format($invitations->total()) }}</span>
        </div>
    </x-slot>

    <div class="pb-16 space-y-6">
        @if ($link)
            <div x-data="{ copied: false }"
                class="bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none rounded-md px-6 py-4">
                <p class="text-sm font-medium text-ink dark:text-ink-dark">{{ __('Invitation link') }}</p>
                <p class="mt-1 text-sm text-muted dark:text-muted-dark">
                    {{ __('Copy it now. It will not be shown again.') }}
                </p>

                <div class="mt-3 flex items-center gap-2">
                    <input x-ref="link" type="text" readonly value="{{ $link }}"
                        @focus="$event.target.select()"
                        aria-label="{{ __('Invitation link') }}"
                        class="block w-full border border-field dark:border-field-dark bg-canvas dark:bg-canvas-dark text-ink dark:text-ink-dark rounded text-sm font-mono focus:border-primary dark:focus:border-primary-dark focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30">

                    {{-- Without the clipboard API (an insecure origin, say) the link is selected instead, ready to copy by hand. --}}
                    <x-primary-button type="button"
                        @click="navigator.clipboard.writeText($refs.link.value).then(() => { copied = true; setTimeout(() => copied = false, 2000); }).catch(() => $refs.link.select())">
                        <span x-show="! copied">{{ __('Copy') }}</span>
                        <span x-show="copied" x-cloak>{{ __('Copied') }}</span>
                    </x-primary-button>
                </div>
            </div>
        @endif

        <div class="bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none rounded-md px-6 py-4">
            <form method="POST" action="{{ route('team.invitations.store') }}" class="flex flex-wrap items-end gap-3">
                @csrf

                <div class="flex-1 min-w-[16rem]">
                    <x-input-label for="label" :value="__('Label (optional)')" />
                    <x-text-input id="label" name="label" type="text" maxlength="255" class="mt-1 block w-full"
                        value="{{ old('label') }}" placeholder="{{ __('Who is this for?') }}" />
                    <x-input-error :messages="$errors->get('label')" class="mt-2" />
                </div>

                <x-primary-button>{{ __('Create invitation') }}</x-primary-button>
            </form>
        </div>

        <div class="bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none overflow-hidden rounded-md">
            @if ($invitations->isEmpty())
                <div class="px-6 py-16 text-center">
                    <p class="text-sm text-muted dark:text-muted-dark">{{ __('No invitations yet.') }}</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-line dark:divide-line-dark">
                        <thead>
                            <tr>
                                <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Label') }}</th>
                                <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Created by') }}</th>
                                <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Created') }}</th>
                                <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Expires') }}</th>
                                <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Status') }}</th>
                                <th scope="col" class="px-6 py-2 text-end text-xs font-medium text-muted dark:text-muted-dark">{{ __('Actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line dark:divide-line-dark">
                            @foreach ($invitations as $invitation)
                                @php $status = $invitation->status(); @endphp
                                <tr class="hover:bg-canvas dark:hover:bg-canvas-dark">
                                    <td class="px-6 py-2 text-sm font-medium text-ink dark:text-ink-dark">{{ $invitation->label ?? '—' }}</td>
                                    <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark">{{ $invitation->creator?->name ?? __('former member') }}</td>
                                    <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark">{{ $invitation->created_at->format('M j, Y') }}</td>
                                    <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark">{{ $invitation->expires_at->format('M j, Y') }}</td>
                                    <td class="px-6 py-2 whitespace-nowrap">
                                        <span class="inline-flex items-center rounded px-1.5 py-0.5 text-xs font-medium {{ $badges[$status] }}">
                                            {{ __(ucfirst($status)) }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-2 whitespace-nowrap text-sm text-end">
                                        @can('revoke', $invitation)
                                            <form method="POST" action="{{ route('team.invitations.destroy', $invitation) }}"
                                                class="inline"
                                                onsubmit="return confirm('{{ __('Revoke this invitation? The link will stop working.') }}');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-error dark:text-error-dark hover:underline">
                                                    {{ __('Revoke') }}
                                                </button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($invitations->hasPages())
                    <div class="px-6 py-4 border-t border-line dark:border-line-dark">
                        {{ $invitations->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>
</x-app-layout>
