@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'border border-line bg-surface text-ink placeholder-muted rounded focus:border-ink focus:ring-1 focus:ring-ink/20']) }}>
