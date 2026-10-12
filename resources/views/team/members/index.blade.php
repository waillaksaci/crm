<x-app-layout>
    <x-slot name="header">
        <div class="flex items-baseline gap-3">
            <h2 class="text-2xl font-semibold tracking-tight text-ink dark:text-ink-dark">
                {{ __('Team members') }}
            </h2>

            <span class="text-sm text-muted dark:text-muted-dark">{{ number_format($members->total()) }}</span>
        </div>
    </x-slot>

    <div class="pb-16 space-y-6">
        <div class="bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none overflow-hidden rounded-md">
            @if ($members->isEmpty())
                <div class="px-6 py-16 text-center">
                    <p class="text-sm text-muted dark:text-muted-dark">{{ __('No members on this page.') }}</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-line dark:divide-line-dark">
                        <thead>
                            <tr>
                                <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Name') }}</th>
                                <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Email') }}</th>
                                <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Role') }}</th>
                                <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Joined') }}</th>
                                <th scope="col" class="px-6 py-2 text-end text-xs font-medium text-muted dark:text-muted-dark">{{ __('Actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line dark:divide-line-dark">
                            @foreach ($members as $member)
                                <tr class="hover:bg-canvas dark:hover:bg-canvas-dark">
                                    <td class="px-6 py-2 text-sm font-medium text-ink dark:text-ink-dark">
                                        <span class="inline-flex items-center gap-2 align-middle">
                                            <x-initials-avatar :name="$member->name" />
                                            {{ $member->name }}
                                        </span>
                                        @if ($member->id === auth()->id())
                                            <span class="ms-1.5 inline-flex items-center rounded px-1.5 py-0.5 text-xs font-medium bg-badge-neutral-tint text-badge-neutral-text dark:bg-badge-dark-neutral-tint dark:text-badge-dark-neutral-text">
                                                {{ __('You') }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark">{{ $member->email }}</td>
                                    <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark">{{ __($member->role->label()) }}</td>
                                    <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark">{{ $member->created_at?->format('M j, Y') ?? '—' }}</td>
                                    <td class="px-6 py-2 whitespace-nowrap text-sm text-end">
                                        @can('remove', $member)
                                            <form method="POST" action="{{ route('team.members.destroy', $member) }}"
                                                class="inline"
                                                onsubmit="return confirm(@js(__('Remove :name? Their customers, leads, deals and activities will move to you, and invitations they created that are still pending will be revoked. They keep their account on a team of their own.', ['name' => $member->name])));">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-error dark:text-error-dark hover:underline">
                                                    {{ __('Remove') }}
                                                </button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($members->hasPages())
                    <div class="px-6 py-4 border-t border-line dark:border-line-dark">
                        {{ $members->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>
</x-app-layout>
