@props(['user'])

{{ $user?->nickname ?? '-' }}
@if ($user?->is_bot)
    <span class="badge bg-secondary" title="Profilo gestito da Midalot: escluso da premi e badge"><i class="bi bi-robot"></i> bot</span>
@endif
@if ($user?->latestMonthlyBadge)
    <span class="badge bg-warning text-dark" title="{{ $user->latestMonthlyBadge->label }}">
        <i class="bi bi-award-fill"></i> {{ $user->latestMonthlyBadge->label }}
    </span>
@endif
