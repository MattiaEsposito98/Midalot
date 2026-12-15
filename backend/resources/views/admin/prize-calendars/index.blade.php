@extends('layouts.admin')

@section('title', 'Calendari a premi')
@section('kicker', 'Premi e avatar')
@section('page-title', 'Calendari a premi')

@section('content')
    @php
        $stateConfig = [
            'programmato' => ['Programmato', 'bg-info text-dark'],
            'in_corso' => ['In corso', 'bg-success'],
            'finito' => ['Finito', 'bg-secondary'],
            'sospeso' => ['Non attivo', 'bg-dark'],
        ];
    @endphp

    <a href="{{ route('admin.prize-calendars.create') }}" class="btn btn-primary mb-3"><i class="bi bi-plus-lg"></i> Nuovo calendario</a>

    @if ($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="alert alert-info">
        <strong><i class="bi bi-info-circle"></i> Come funzionano i calendari</strong>
        <ul class="mb-0 mt-1">
            <li>Una casella al giorno: si apre <b>solo nel suo giorno</b>, quelle perse non si recuperano. Le monete arrivano subito.</li>
            <li>Pagina del sito, banner in Home e premi <b>partono e finiscono da soli</b> nelle date scelte.</li>
            <li>Nei giorni di <b>annuncio</b> scelti, la Home mostra già un banner "si parte il..." e la pagina fa vedere le caselle ancora chiuse. Il banner si può chiudere con la X.</li>
            <li>Per un nuovo evento usa <b>Duplica</b>: copia caselle e premi, poi cambi nome, date e colori e lo attivi.</li>
            <li>Dal primo giorno <b>date e premi sono bloccati</b>; testi, icona e colori si possono ancora cambiare.</li>
            <li>Può essere attivo <b>un solo calendario alla volta</b>. Prima dell'inizio, entrando nel sito con un account admin, lo vedi in anteprima su <code>/calendario</code>.</li>
        </ul>
    </div>

    @forelse ($calendars as $calendar)
        @php
            [$stateLabel, $stateClass] = $stateConfig[$calendar->state()];
            $s = $stats[$calendar->id];
            $fullPrize = collect([$calendar->full_coins > 0 ? $calendar->full_coins.' monete' : null, $calendar->fullItem?->name])->filter()->implode(' + ');
        @endphp
        <section class="admin-card mb-4">
            <div class="admin-card-header">
                <div>
                    <h2 class="admin-section-title mb-1">
                        <i class="bi {{ $calendar->icon }}"></i> {{ $calendar->name }}
                        <span class="badge {{ $stateClass }} ms-1">{{ $stateLabel }}</span>
                    </h2>
                    <p class="admin-muted mb-0">
                        Dal <b>{{ $calendar->starts_on->format('d/m/Y') }}</b> al <b>{{ $calendar->ends_on->format('d/m/Y') }}</b> · {{ $calendar->length() }} caselle
                        @if ($calendar->state() === 'programmato' && $calendar->announce_days > 0)
                            · annuncio in Home dal <b>{{ $calendar->starts_on->copy()->subDays($calendar->announce_days)->format('d/m') }}</b>
                        @endif
                        @if ($calendar->description)
                            · {{ $calendar->description }}
                        @endif
                    </p>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <a href="{{ route('admin.prize-calendars.edit', $calendar) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i> Modifica</a>
                    <form method="POST" action="{{ route('admin.prize-calendars.duplicate', $calendar) }}">
                        @csrf
                        <button class="btn btn-sm btn-outline-primary"><i class="bi bi-copy"></i> Duplica</button>
                    </form>
                    @if ($calendar->state() !== 'finito')
                        <form method="POST" action="{{ route('admin.prize-calendars.toggle', $calendar) }}"
                            onsubmit="return {{ $calendar->state() === 'in_corso' ? "confirm('Il calendario è in corso: sospendendolo gli utenti non potranno aprire le caselle. Continuare?')" : 'true' }}">
                            @csrf
                            <button class="btn btn-sm btn-outline-secondary">{{ $calendar->is_active ? 'Sospendi' : 'Attiva' }}</button>
                        </form>
                    @endif
                    @if ($s['users'] === 0)
                        <form method="POST" action="{{ route('admin.prize-calendars.destroy', $calendar) }}" onsubmit="return confirm('Eliminare il calendario?')">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger">Elimina</button>
                        </form>
                    @endif
                </div>
            </div>
            <div class="admin-card-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-3">
                        <div class="small text-uppercase fw-bold admin-muted">Hanno partecipato</div>
                        <div class="fs-5 fw-bold">{{ $s['users'] }} {{ $s['users'] === 1 ? 'utente' : 'utenti' }}</div>
                    </div>
                    <div class="col-md-3">
                        <div class="small text-uppercase fw-bold admin-muted">Monete date</div>
                        <div class="fs-5 fw-bold">{{ number_format($s['coins'], 0, ',', '.') }}</div>
                        <div class="small admin-muted">massimo {{ number_format($calendar->days->sum('coins') + $calendar->streak_coins + $calendar->full_coins, 0, ',', '.') }} a utente</div>
                    </div>
                    <div class="col-md-6">
                        <div class="small text-uppercase fw-bold admin-muted">Premi per la costanza</div>
                        @if ($calendar->streak_days > 0)
                            <div>{{ $calendar->streak_days }} giorni di fila: {{ $calendar->streak_coins }} monete · <b>{{ $s['streak'] }}</b> utenti</div>
                        @endif
                        @if ($calendar->min_boxes > 0)
                            <div>{{ $calendar->min_boxes }} caselle: {{ $calendar->minItem?->name ?? 'oggetto eliminato' }} · <b>{{ $s['min'] }}</b> utenti</div>
                        @endif
                        <div>Tutte le caselle: {{ $fullPrize ?: 'nessun premio' }} · <b>{{ $s['full'] }}</b> utenti</div>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr><th>Giorno</th><th>Monete</th><th>Oggetto</th><th>Gioco consigliato</th><th>Caselle aperte</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($calendar->days as $day)
                                <tr @class(['table-warning' => $calendar->todayPosition() === $day->position])>
                                    <td>{{ $day->position }}. {{ $calendar->dateOf($day->position)->locale('it')->translatedFormat('D j M') }}</td>
                                    <td>{{ $day->coins }}</td>
                                    <td>
                                        @if ($day->item)
                                            <span class="badge bg-warning text-dark"><i class="bi bi-gift-fill"></i> {{ $day->item->name }}</span>
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td>{{ $games[$day->game]['label'] ?? '-' }}</td>
                                    <td>{{ $s['by_day'][$day->position] ?? 0 }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    @empty
        <div class="admin-card"><div class="admin-card-body admin-muted">Nessun calendario. Creane uno con «Nuovo calendario».</div></div>
    @endforelse
@endsection
