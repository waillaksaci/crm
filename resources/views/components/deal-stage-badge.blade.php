@props(['stage'])

@php
    $labels = [
        'prospecting' => 'Prospecting',
        'qualification' => 'Qualification',
        'proposal' => 'Proposal',
        'negotiation' => 'Negotiation',
        'won' => 'Won',
        'lost' => 'Lost',
    ];
@endphp

<span @class([
    'inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium',
    'bg-gray-100 text-gray-800' => $stage === 'prospecting',
    'bg-blue-100 text-blue-800' => $stage === 'qualification',
    'bg-amber-100 text-amber-800' => $stage === 'proposal',
    'bg-purple-100 text-purple-800' => $stage === 'negotiation',
    'bg-green-100 text-green-800' => $stage === 'won',
    'bg-red-100 text-red-800' => $stage === 'lost',
])>
    {{ $labels[$stage] ?? ucfirst($stage) }}
</span>
