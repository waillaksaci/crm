@php
    $total = $customers->count() + $contacts->count() + $leads->count() + $deals->count();

    $group = 'px-3 pt-2 pb-1 text-xs font-medium text-muted dark:text-muted-dark';
    $row = 'block px-3 py-2 hover:bg-canvas dark:hover:bg-line-dark data-[active=true]:bg-canvas dark:data-[active=true]:bg-line-dark focus:outline-none';
    $name = 'text-sm text-ink dark:text-ink-dark truncate';
    $context = 'text-xs text-muted dark:text-muted-dark truncate';
@endphp

@if ($tooShort)
    <p class="px-3 py-3 text-sm text-muted dark:text-muted-dark">
        {{ __('Type at least two characters to search.') }}
    </p>
@elseif ($total === 0)
    <p class="px-3 py-3 text-sm text-muted dark:text-muted-dark">
        {{ __('No matches for ":term".', ['term' => $term]) }}
    </p>
@else
    <div role="listbox" aria-label="{{ __('Search results') }}">

        @if ($customers->isNotEmpty())
            <p class="{{ $group }}">{{ __('Customers') }}</p>
            @foreach ($customers as $customer)
                <a role="option" aria-selected="false" data-search-result
                    href="{{ route('customers.show', $customer) }}" class="{{ $row }}">
                    <span class="{{ $name }} block">{{ $customer->company_name }}</span>
                    <span class="{{ $context }} block">{{ $customer->industry ?: ($customer->email ?: __('No industry recorded')) }}</span>
                </a>
            @endforeach
        @endif

        @if ($contacts->isNotEmpty())
            <p class="{{ $group }}">{{ __('Contacts') }}</p>
            @foreach ($contacts as $contact)
                <a role="option" aria-selected="false" data-search-result
                    href="{{ route('customers.show', $contact->customer_id) }}" class="{{ $row }}">
                    <span class="{{ $name }} block">{{ $contact->first_name }} {{ $contact->last_name }}</span>
                    <span class="{{ $context }} block">{{ $contact->customer?->company_name ?? $contact->email }}</span>
                </a>
            @endforeach
        @endif

        @if ($leads->isNotEmpty())
            <p class="{{ $group }}">{{ __('Leads') }}</p>
            @foreach ($leads as $lead)
                <a role="option" aria-selected="false" data-search-result
                    href="{{ route('leads.show', $lead) }}" class="{{ $row }}">
                    <span class="{{ $name }} block">{{ $lead->name }}</span>
                    <span class="{{ $context }} block">
                        {{ $lead->status->label() }}@if ($lead->company) &middot; {{ $lead->company }} @endif
                    </span>
                </a>
            @endforeach
        @endif

        @if ($deals->isNotEmpty())
            <p class="{{ $group }}">{{ __('Deals') }}</p>
            @foreach ($deals as $deal)
                <a role="option" aria-selected="false" data-search-result
                    href="{{ route('deals.show', $deal) }}" class="{{ $row }}">
                    <span class="{{ $name }} block">{{ $deal->title }}</span>
                    <span class="{{ $context }} block">
                        ${{ number_format($deal->value, 0) }} &middot; {{ $deal->stage->label() }}
                    </span>
                </a>
            @endforeach
        @endif

    </div>
@endif
