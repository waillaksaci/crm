@props(['stage'])

@php
    $stages = \App\Enums\DealStage::cases();
    $position = array_search($stage, $stages, true);
@endphp

{{--
    Where the deal sits among the six stages. Display only: changing the stage
    stays with the form in the side column.

    Steps before the current one are filled, the current one is filled and
    named in ink, later ones are outlined. The whole track takes the current
    stage's colour, so a won deal reads as success and a lost one as muted.

    Won and Lost are alternative endings rather than consecutive steps, so on
    a lost deal Won is drawn as not reached instead of as a step that was
    passed.
--}}
<ol aria-label="{{ __('Deal stage') }}" class="grid grid-cols-2 gap-x-1.5 gap-y-3 sm:grid-cols-3 lg:grid-cols-6">
    @foreach ($stages as $index => $step)
        @php
            $current = $step === $stage;
            $passed = $index < $position
                && ! ($stage === \App\Enums\DealStage::Lost && $step === \App\Enums\DealStage::Won);
        @endphp

        <li @if ($current) aria-current="step" @endif>
            <span @class([
                'block h-1.5 rounded-full',
                $stage->fillClasses() => $current || $passed,
                'border border-field dark:border-field-dark' => ! $current && ! $passed,
            ])></span>

            <span @class([
                'mt-1.5 block text-xs',
                'font-medium text-ink dark:text-ink-dark' => $current,
                'text-muted dark:text-muted-dark' => ! $current,
            ])>
                {{ $step->label() }}
                @unless ($current)
                    <span class="sr-only">{{ $passed ? __('(passed)') : __('(not reached)') }}</span>
                @endunless
            </span>
        </li>
    @endforeach
</ol>
