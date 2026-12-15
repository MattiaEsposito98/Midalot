@extends('layouts.admin')

@section('title', $calendar->exists ? 'Modifica calendario' : 'Nuovo calendario')
@section('kicker', 'Calendari a premi')
@section('page-title', $calendar->exists ? 'Modifica: '.$calendar->name : 'Nuovo calendario a premi')

@section('content')
    @php
        $days = array_values(old('days', $calendar->days->map(fn ($d) => ['coins' => $d->coins, 'avatar_item_id' => $d->avatar_item_id, 'game' => $d->game])->all()));
        $gameLabels = array_map(fn ($g) => $g['label'], $games);
    @endphp

    <a href="{{ route('admin.prize-calendars.index') }}" class="btn btn-sm btn-outline-secondary mb-3"><i class="bi bi-arrow-left"></i> Tutti i calendari</a>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($locked)
        <div class="alert alert-warning"><i class="bi bi-lock-fill"></i> Il calendario è già iniziato: si possono cambiare solo nome, frase, icona e colori. Per date e premi nuovi usa <b>Duplica</b>.</div>
    @endif

    <form method="POST" action="{{ $calendar->exists ? route('admin.prize-calendars.update', $calendar) : route('admin.prize-calendars.store') }}">
        @csrf
        @if ($calendar->exists)
            @method('PUT')
        @endif

        <section class="admin-card mb-4">
            <div class="admin-card-header"><h2 class="admin-section-title">Calendario</h2></div>
            <div class="admin-card-body row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="name">Nome (lo vedono gli utenti)</label>
                    <input type="text" id="name" name="name" class="form-control" maxlength="80" required value="{{ old('name', $calendar->name) }}" placeholder="Calendario dell'estate">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="icon">Icona</label>
                    <select id="icon" name="icon" class="form-select">
                        @foreach ($icons as $value => $label)
                            <option value="{{ $value }}" @selected(old('icon', $calendar->icon) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="palette">Colori</label>
                    <select id="palette" name="palette" class="form-select">
                        @foreach ($palettes as $value => $label)
                            <option value="{{ $value }}" @selected(old('palette', $calendar->palette) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label" for="description">Frase (facoltativa)</label>
                    <input type="text" id="description" name="description" class="form-control" maxlength="255" value="{{ old('description', $calendar->description) }}" placeholder="Ogni giorno una casella da aprire e un premio da scoprire!">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="starts_on">Primo giorno</label>
                    <input type="date" id="starts_on" name="starts_on" class="form-control" required @disabled($locked) value="{{ old('starts_on', $calendar->starts_on?->toDateString()) }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="ends_on">Ultimo giorno (compreso)</label>
                    <input type="date" id="ends_on" name="ends_on" class="form-control" required @disabled($locked) value="{{ old('ends_on', $calendar->ends_on?->toDateString()) }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="announce_days">Annuncio in Home (giorni prima)</label>
                    <input type="number" id="announce_days" name="announce_days" class="form-control" min="0" max="14" required @disabled($locked) value="{{ old('announce_days', $calendar->announce_days) }}">
                    <div class="form-text">0 = nessun annuncio.</div>
                </div>
                <div class="col-md-3 d-flex align-items-center">
                    <div class="form-check form-switch">
                        <input type="hidden" name="is_active" value="0">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active" @checked(old('is_active', $calendar->is_active))>
                        <label class="form-check-label" for="is_active">Attivo (parte da solo alla data scelta)</label>
                    </div>
                </div>
            </div>
        </section>

        <fieldset @disabled($locked)>
            <section class="admin-card mb-4">
                <div class="admin-card-header">
                    <div>
                        <h2 class="admin-section-title">Caselle</h2>
                        <p class="admin-muted mb-0">Una per ogni giorno: cambiano da sole con le date. Totale: <b id="coinsTotal">0</b> monete.
                            In alcune puoi mettere anche un oggetto: gli utenti vedono un pacchetto sulla casella, ma non cosa contiene. Chi lo possiede già riceve {{ $duplicateCoins }} monete in più al suo posto.</p>
                    </div>
                </div>
                <div class="admin-card-body">
                    <p id="daysHint" class="admin-muted mb-0">Scegli primo e ultimo giorno (massimo {{ $maxDays }} caselle).</p>
                    <div id="daysRows" class="row g-2"></div>
                </div>
            </section>

            <section class="admin-card mb-4">
                <div class="admin-card-header">
                    <div>
                        <h2 class="admin-section-title">Premi per la costanza</h2>
                        <p class="admin-muted mb-0">Arrivano una volta sola, appena si raggiunge il traguardo. Metti 0 per non usare un premio. Chi possiede già un oggetto non riceve altro al suo posto: meglio scegliere esclusivi mai messi in vendita.</p>
                    </div>
                </div>
                <div class="admin-card-body row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="streak_days">Giorni di fila</label>
                        <input type="number" id="streak_days" name="streak_days" class="form-control" min="0" required value="{{ old('streak_days', $calendar->streak_days) }}">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="streak_coins">Monete per i giorni di fila</label>
                        <input type="number" id="streak_coins" name="streak_coins" class="form-control" min="0" max="10000" required value="{{ old('streak_coins', $calendar->streak_coins) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="min_boxes">Caselle minime</label>
                        <input type="number" id="min_boxes" name="min_boxes" class="form-control" min="0" required value="{{ old('min_boxes', $calendar->min_boxes) }}">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="min_item_id">Oggetto per le caselle minime</label>
                        @include('admin.prize-calendars._item-select', ['field' => 'min_item_id', 'value' => $calendar->min_item_id])
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="full_coins">Monete per il calendario completo</label>
                        <input type="number" id="full_coins" name="full_coins" class="form-control" min="0" max="10000" required value="{{ old('full_coins', $calendar->full_coins) }}">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="full_item_id">Oggetto o titolo per il calendario completo</label>
                        @include('admin.prize-calendars._item-select', ['field' => 'full_item_id', 'value' => $calendar->full_item_id])
                    </div>
                </div>
            </section>
        </fieldset>

        <button type="submit" class="btn btn-primary btn-lg">{{ $calendar->exists ? 'Salva calendario' : 'Crea calendario' }}</button>
    </form>

    <script>
        (() => {
            const games = @json($gameLabels);
            const items = @json($itemOptions);
            const maxDays = @json($maxDays);
            const saved = @json($days);
            const from = document.getElementById('starts_on');
            const to = document.getElementById('ends_on');
            const rows = document.getElementById('daysRows');
            const hint = document.getElementById('daysHint');
            const DAY = 86400000;

            // Accorciando e riallungando le date non si perde quanto scritto.
            const remember = () => rows.querySelectorAll('[data-day]').forEach((row, i) => {
                const [item, game] = row.querySelectorAll('select');
                saved[i] = { coins: row.querySelector('input').value, avatar_item_id: item.value, game: game.value };
            });
            const total = () => {
                document.getElementById('coinsTotal').textContent =
                    [...rows.querySelectorAll('input')].reduce((sum, el) => sum + (parseInt(el.value, 10) || 0), 0);
            };

            const render = () => {
                remember();
                // In UTC ogni giorno dura 24 ore: niente sorprese con il cambio dell'ora.
                const start = Date.parse(from.value + 'T00:00:00Z');
                const length = Math.round((Date.parse(to.value + 'T00:00:00Z') - start) / DAY) + 1;
                const valid = length >= 1 && length <= maxDays;
                rows.replaceChildren();
                hint.hidden = valid;

                for (let i = 0; valid && i < length; i++) {
                    const day = saved[i] || { coins: 30, avatar_item_id: '', game: '' };
                    const label = new Date(start + i * DAY).toLocaleDateString('it-IT', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' });
                    const col = document.createElement('div');
                    col.className = 'col-12';
                    col.dataset.day = i + 1;
                    col.innerHTML = `<div class="input-group input-group-sm">
                        <span class="input-group-text" style="min-width:8rem"></span>
                        <input type="number" class="form-control" min="0" max="5000" required style="max-width:5.5rem">
                        <select class="form-select"><option value="">Solo monete</option></select>
                        <select class="form-select"><option value="">Nessun gioco</option></select></div>`;
                    col.querySelector('span').textContent = `${i + 1}. ${label}`;
                    const input = col.querySelector('input');
                    input.name = `days[${i}][coins]`;
                    input.value = day.coins;
                    input.setAttribute('aria-label', `Monete ${label}`);
                    const [itemSelect, select] = col.querySelectorAll('select');
                    itemSelect.name = `days[${i}][avatar_item_id]`;
                    itemSelect.setAttribute('aria-label', `Oggetto ${label}`);
                    Object.entries(items).forEach(([group, list]) => {
                        const optgroup = document.createElement('optgroup');
                        optgroup.label = group;
                        list.forEach((it) => optgroup.append(new Option(it.name, it.id)));
                        itemSelect.append(optgroup);
                    });
                    itemSelect.value = day.avatar_item_id || '';
                    select.name = `days[${i}][game]`;
                    select.setAttribute('aria-label', `Gioco ${label}`);
                    Object.entries(games).forEach(([key, name]) => select.add(new Option(name, key)));
                    select.value = day.game || '';
                    rows.append(col);
                }
                total();
            };

            from.addEventListener('change', render);
            to.addEventListener('change', render);
            rows.addEventListener('input', total);
            render();
        })();
    </script>
@endsection
