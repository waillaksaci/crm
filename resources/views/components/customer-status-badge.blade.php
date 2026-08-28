@props(['status'])

@php
    $labels = [
        'active' => 'Active',
        'inactive' => 'Inactive',
    ];
@endphp

<span @class([
    'inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium',
    'bg-green-100 text-green-800' => $status === 'active',
    'bg-gray-100 text-gray-800' => $status === 'inactive',
])>
    {{ $labels[$status] ?? ucfirst($status) }}
</span>
