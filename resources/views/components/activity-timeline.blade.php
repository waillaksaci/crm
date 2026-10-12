@props(['subject', 'type'])

@php
    // Newest first. The relation is eager-loaded by the show pages.
    $activities = $subject->activities->sortByDesc('created_at');
@endphp

<div class="bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none overflow-hidden rounded-md">
    <div class="p-6">
        <h3 class="text-base font-semibold text-ink dark:text-ink-dark">{{ __('Activity') }}</h3>

        {{-- Add activity --}}
        <form method="POST" action="{{ route('activities.store', ['type' => $type, 'id' => $subject->id]) }}" class="mt-4">
            @csrf

            <div>
                <label for="activity-body" class="sr-only">{{ __('Activity') }}</label>
                <textarea id="activity-body" name="body" rows="2" required
                    placeholder="{{ __('Log a note, call, email or meeting…') }}"
                    class="block w-full border border-field dark:border-field-dark bg-surface dark:bg-surface-dark text-ink dark:text-ink-dark placeholder-muted dark:placeholder-muted-dark rounded text-sm focus:border-primary dark:focus:border-primary-dark focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30">{{ old('body') }}</textarea>
                <x-input-error :messages="$errors->get('body')" class="mt-2" />
            </div>

            <div class="mt-3 flex flex-wrap items-end gap-3">
                <div>
                    <label for="activity-type" class="block text-xs font-medium text-muted dark:text-muted-dark">{{ __('Type') }}</label>
                    <select id="activity-type" name="type"
                        class="mt-1 block border border-field dark:border-field-dark bg-surface dark:bg-surface-dark text-ink dark:text-ink-dark rounded text-sm focus:border-primary dark:focus:border-primary-dark focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30">
                        @foreach (\App\Enums\ActivityType::cases() as $case)
                            <option value="{{ $case->value }}" @selected(old('type') === $case->value)>{{ $case->label() }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="activity-due-at" class="block text-xs font-medium text-muted dark:text-muted-dark">{{ __('Follow up (optional)') }}</label>
                    <input id="activity-due-at" name="due_at" type="date" value="{{ old('due_at') }}"
                        class="mt-1 block border border-field dark:border-field-dark bg-surface dark:bg-surface-dark text-ink dark:text-ink-dark rounded text-sm focus:border-primary dark:focus:border-primary-dark focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30">
                </div>

                <x-primary-button>{{ __('Add') }}</x-primary-button>
            </div>

            <x-input-error :messages="$errors->get('type')" class="mt-2" />
            <x-input-error :messages="$errors->get('due_at')" class="mt-2" />
        </form>

        {{-- Timeline --}}
        @if ($activities->isEmpty())
            <p class="mt-6 text-sm text-muted dark:text-muted-dark">{{ __('Nothing logged yet.') }}</p>
        @else
            <ul class="mt-6 divide-y divide-line dark:divide-line-dark">
                @foreach ($activities as $activity)
                    <li class="py-3 flex gap-3">
                        <span class="shrink-0 flex items-center h-[1.4rem]">
                            <svg class="w-[18px] h-[18px] text-muted dark:text-muted-dark" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="{{ $activity->type->icon() }}" />
                            </svg>
                        </span>

                        <div class="min-w-0 flex-1">
                            <p class="text-sm text-ink dark:text-ink-dark whitespace-pre-line">{{ $activity->body }}</p>

                            <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted dark:text-muted-dark">
                                <span>{{ $activity->type->label() }}</span>
                                <span aria-hidden="true">·</span>
                                <span class="inline-flex items-center gap-1.5">
                                    <x-initials-avatar :name="$activity->user->name" />
                                    {{ $activity->user->name }}
                                </span>
                                <span aria-hidden="true">·</span>
                                <time datetime="{{ $activity->created_at->toIso8601String() }}" title="{{ $activity->created_at->format('M j, Y g:ia') }}">
                                    {{ $activity->created_at->diffForHumans() }}
                                </time>

                                @if ($activity->completed_at)
                                    <span aria-hidden="true">·</span>
                                    <span class="text-badge-success-text dark:text-badge-dark-success-text">{{ __('Done') }}</span>
                                @elseif ($activity->due_at)
                                    <span aria-hidden="true">·</span>
                                    <span @class(['text-error dark:text-error-dark' => $activity->due_at->isPast(), 'text-badge-warning-text dark:text-badge-dark-warning-text' => ! $activity->due_at->isPast()])>
                                        {{ $activity->due_at->isPast() ? __('Overdue') : __('Due') }}
                                        {{ $activity->due_at->format('M j') }}
                                    </span>
                                @endif
                            </div>
                        </div>

                        <div class="shrink-0 flex items-start gap-1">
                            @if ($activity->isOutstanding())
                                <form method="POST" action="{{ route('activities.complete', $activity) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="text-xs font-medium text-primary-strong dark:text-primary-dark-strong underline hover:no-underline">
                                        {{ __('Complete') }}
                                    </button>
                                </form>
                            @endif

                            <form method="POST" action="{{ route('activities.destroy', $activity) }}"
                                onsubmit="return confirm('{{ __('Delete this activity? This cannot be undone.') }}');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="ms-2 text-xs text-error dark:text-error-dark hover:underline">
                                    {{ __('Delete') }}
                                </button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
