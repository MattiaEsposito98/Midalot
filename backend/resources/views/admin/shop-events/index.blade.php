@extends('layouts.admin')

@section('title', 'Eventi del negozio')
@section('kicker', 'Avatar e negozio')
@section('page-title', 'Eventi del negozio')

@section('content')
    @php
        $stateConfig = [
            'programmato' => ['Programmato', 'bg-info text-dark'],
            'in_corso' => ['In corso', 'bg-success'],
            'solo_esclusivi' => ['Sconto finito · esclusivi ancora in vendita', 'bg-warning text-dark'],
            'finito' => ['Finito', 'bg-secondary'],
            'sospeso' => ['Sospeso', 'bg-dark'],
        ];
    @endphp

    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="{{ route('admin.shop-events.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Nuovo evento</a>
        <a href="{{ route('admin.avatar.showcase') }}" class="btn btn-outline-secondary"><i class="bi bi-shop"></i> Vetrina settimanale</a>
        <a href="{{ route('admin.avatar.index') }}" class="btn btn-outline-secondary"><i class="bi bi-person-badge"></i> Tutti gli oggetti</a>
    </div>

    <div class="alert alert-info">
        <strong><i class="bi bi-info-circle"></i> Come funzionano gli eventi</strong>
        <ul class="mb-0 mt-1">
            <li>Un evento ha un <b>inizio</b> e una <b>fine</b>: parte e finisce da solo, non serve fare nulla in quei giorni.</li>
            <li><b>Oggetti in sconto</b>: oggetti normali del negozio che durante l'evento costano lo sconto indicato. Se un oggetto è anche in vetrina o in una promozione, vale lo sconto più alto.</li>
            <li><b>Esclusivi</b>: oggetti che si possono comprare <b>solo</b> nel periodo dell'evento (dall'inizio alla "fine esclusivi", se diversa dalla fine dell'evento). Prima e dopo non si vedono nel negozio; chi li compra li tiene per sempre. Gli esclusivi non hanno mai sconti.</li>
            <li><b>Monete regalo</b>: se indicate, all'inizio dell'evento tutti gli utenti (email verificata) le ricevono una sola volta, con l'avviso "Hai ricevuto un regalo!".</li>
            <li>Nel negozio gli utenti vedono un riquadro per ogni evento in corso, con il conto alla rovescia.</li>
        </ul>
    </div>

    @if ($events->isEmpty())
        <div class="admin-card"><div class="admin-card-body admin-muted">Nessun evento. Creane uno con «Nuovo evento».</div></div>
    @endif

    @foreach ($events as $event)
        @php
            [$stateLabel, $stateClass] = $stateConfig[$event->state()] ?? [$event->state(), 'bg-secondary'];
            $sale = $event->items->where('pivot.role', 'sale');
            $exclusive = $event->items->where('pivot.role', 'exclusive');
        @endphp
        <section class="admin-card mb-4">
            <div class="admin-card-header">
                <div>
                    <h2 class="admin-section-title mb-1">
                        <i class="bi {{ $event->icon ?? 'bi-calendar-event' }}"></i> {{ $event->name }}
                        <span class="badge {{ $stateClass }} ms-1">{{ $stateLabel }}</span>
                    </h2>
                    <p class="admin-muted mb-0">
                        <i class="bi bi-calendar-range"></i>
                        Dal <b>{{ $event->starts_at->format('d/m/Y H:i') }}</b> al <b>{{ $event->ends_at->format('d/m/Y H:i') }}</b>
                        @if ($event->description)
                            · {{ $event->description }}
                        @endif
                    </p>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <a href="{{ route('admin.shop-events.edit', $event) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i> Modifica</a>
                    <form method="POST" action="{{ route('admin.shop-events.toggle', $event) }}">
                        @csrf
                        <button class="btn btn-sm btn-outline-secondary">{{ $event->is_active ? 'Sospendi' : 'Riattiva' }}</button>
                    </form>
                    <form method="POST" action="{{ route('admin.shop-events.destroy', $event) }}" onsubmit="return confirm('Eliminare l\'evento? I suoi esclusivi si chiudono (chi li ha comprati li tiene).')">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-sm btn-outline-danger">Elimina</button>
                    </form>
                </div>
            </div>
            <div class="admin-card-body">
                <div class="row g-3 mb-2">
                    <div class="col-md-4">
                        <div class="small text-uppercase fw-bold admin-muted">Sconto</div>
                        <div>{{ $event->discount > 0 ? $event->discount.'% su '.$sale->count().' oggetti' : 'Nessuno' }}</div>
                    </div>
                    <div class="col-md-4">
                        <div class="small text-uppercase fw-bold admin-muted">Esclusivi in vendita</div>
                        <div>
                            @if ($exclusive->isNotEmpty())
                                {{ $exclusive->count() }} oggetti, dal {{ $event->starts_at->format('d/m') }} al {{ $event->exclusivesEnd()->format('d/m/Y H:i') }}
                            @else
                                Nessuno
                            @endif
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="small text-uppercase fw-bold admin-muted">Monete regalo</div>
                        <div>
                            @if ($event->gift_coins > 0)
                                {{ $event->gift_coins }} monete a tutti
                                @if ($event->gift_sent_at)
                                    <span class="badge bg-success">mandate il {{ $event->gift_sent_at->format('d/m H:i') }}</span>
                                @else
                                    <span class="badge bg-light text-dark border">partono all'inizio</span>
                                @endif
                            @else
                                Nessun regalo
                            @endif
                        </div>
                    </div>
                </div>

                @if ($sale->isNotEmpty())
                    <div class="fw-bold small mt-2 mb-1"><i class="bi bi-tag"></i> In sconto</div>
                    <div class="d-flex flex-wrap gap-1 mb-2">
                        @foreach ($sale as $item)
                            <span class="badge bg-light text-dark border">
                                {{ $item->name }} · <s>{{ $item->price }}</s> {{ (int) round($item->price * (100 - $event->discount) / 100) }}
                            </span>
                        @endforeach
                    </div>
                @endif

                @if ($exclusive->isNotEmpty())
                    <div class="fw-bold small mt-2 mb-1"><i class="bi bi-gem"></i> Esclusivi</div>
                    <div class="d-flex flex-wrap gap-1">
                        @foreach ($exclusive as $item)
                            <span class="badge bg-warning text-dark">
                                {{ $item->name }} · {{ $slotLabels[$item->slot] ?? $item->slot }} · {{ $item->price }}
                            </span>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    @endforeach
@endsection
