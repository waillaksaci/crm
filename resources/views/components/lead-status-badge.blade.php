@props(['status'])

@php
    $labels = [
        'new' => 'New',
        'contacted' => 'Contacted',
        'qualified' => 'Qualified',
        'unqualified' => 'Unqualified',
        'converted' => 'Converted',
    ];
@endphp

<span @class([
    'inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium',
    'bg-blue-100 text-blue-800' => $status === 'new',
    'bg-yellow-100 text-yellow-800' => $status === 'contacted',
    'bg-purple-100 text-purple-800' => $status === 'qualified',
    'bg-gray-100 text-gray-800' => $status === 'unqualified',
    'bg-green-100 text-green-800' => $status === 'converted',
])>
    {{ $labels[$status] ?? ucfirst($status) }}
</span>
