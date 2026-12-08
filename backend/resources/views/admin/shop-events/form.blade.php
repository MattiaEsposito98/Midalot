@extends('layouts.admin')

@section('title', $event->exists ? 'Modifica evento' : 'Nuovo evento')
@section('kicker', 'Eventi del negozio')
@section('page-title', $event->exists ? 'Modifica evento: '.$event->name : 'Nuovo evento del negozio')

@section('content')
    <a href="{{ route('admin.shop-events.index') }}" class="btn btn-sm btn-outline-secondary mb-3"><i class="bi bi-arrow-left"></i> Tutti gli eventi</a>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @php
        $fmt = fn ($d) => $d ? $d->format('Y-m-d\TH:i') : '';
        $isSelected = fn ($key, $role) => in_array($key, old($role === 'sale' ? 'sale_items' : 'exclusive_items', array_keys(array_filter($selected, fn ($r) => $r === $role))), true);
    @endphp

    <form method="POST" action="{{ $event->exists ? route('admin.shop-events.update', $event) : route('admin.shop-events.store') }}">
        @csrf
        @if ($event->exists)
            @method('PUT')
        @endif

        <section class="admin-card mb-4">
            <div class="admin-card-header"><h2 class="admin-section-title">Evento</h2></div>
            <div class="admin-card-body row g-3">
                <div class="col-md-5">
                    <label class="form-label">Nome (lo vedono gli utenti)</label>
                    <input type="text" name="name" class="form-control" maxlength="80" required value="{{ old('name', $event->name) }}" placeholder="Settimana dei supereroi">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Icona</label>
                    <select name="icon" class="form-select">
                        @foreach ($icons as $value => $label)
                            <option value="{{ $value }}" @selected(old('icon', $event->icon) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <div class="form-check form-switch">
                        <input type="hidden" name="is_active" value="0">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active" @checked(old('is_active', $event->is_active))>
                        <label class="form-check-label" for="is_active">Attivo</label>
                    </div>
                </div>
                <div class="col-12">
                    <label class="form-label">Frase per il negozio (facoltativa)</label>
                    <input type="text" name="description" class="form-control" maxlength="255" value="{{ old('description', $event->description) }}" placeholder="Costumi da eroe a metà prezzo e oggetti esclusivi solo per pochi giorni!">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Inizio</label>
                    <input type="datetime-local" name="starts_at" class="form-control" required value="{{ old('starts_at', $fmt($event->starts_at)) }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Fine (sconto e evento)</label>
                    <input type="datetime-local" name="ends_at" class="form-control" required value="{{ old('ends_at', $fmt($event->ends_at)) }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Fine vendita esclusivi (facoltativa)</label>
                    <input type="datetime-local" name="exclusives_until" class="form-control" value="{{ old('exclusives_until', $fmt($event->exclusives_until)) }}">
                    <div class="form-text">Vuota = gli esclusivi chiudono con l'evento.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Sconto sugli oggetti in sconto (%)</label>
                    <input type="number" name="discount" class="form-control" min="0" max="90" required value="{{ old('discount', $event->discount) }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Monete regalo a tutti all'inizio</label>
                    <input type="number" name="gift_coins" class="form-control" min="0" max="5000" required value="{{ old('gift_coins', $event->gift_coins) }}" @readonly($event->gift_sent_at)>
                    <div class="form-text">
                        @if ($event->gift_sent_at)
                            Già mandate il {{ $event->gift_sent_at->format('d/m/Y H:i') }}.
                        @else
                            0 = nessun regalo. Arrivano una sola volta, appena inizia l'evento.
                        @endif
                    </div>
                </div>
            </div>
        </section>

        @foreach ([['sale', 'Oggetti in sconto', 'sale_items', $saleGroups, 'Oggetti normali del negozio: durante l\'evento costano lo sconto indicato.'], ['exclusive', 'Oggetti esclusivi', 'exclusive_items', $exclusiveGroups, 'In vendita solo nel periodo dell\'evento, senza sconto. Prima e dopo non si vedono nel negozio.']] as [$role, $title, $field, $groups, $help])
            <section class="admin-card mb-4">
                <div class="admin-card-header">
                    <div>
                        <h2 class="admin-section-title">{{ $title }}</h2>
                        <p class="admin-muted mb-0">{{ $help }}</p>
                    </div>
                </div>
                <div class="admin-card-body">
                    @forelse ($groups as $groupName => $list)
                        <div class="mb-3">
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="fw-bold">{{ $groupName }}</span>
                                <button type="button" class="btn btn-sm btn-link p-0" onclick="this.closest('.mb-3').querySelectorAll('input[type=checkbox]').forEach(c => c.checked = true)">seleziona tutti</button>
                                <button type="button" class="btn btn-sm btn-link p-0 text-secondary" onclick="this.closest('.mb-3').querySelectorAll('input[type=checkbox]').forEach(c => c.checked = false)">nessuno</button>
                            </div>
                            <div class="row g-1">
                                @foreach ($list as $item)
                                    <div class="col-lg-3 col-md-4 col-sm-6">
                                        <label class="form-check">
                                            <input type="checkbox" name="{{ $field }}[]" value="{{ $item->key }}" class="form-check-input" @checked($isSelected($item->key, $role))>
                                            <span class="form-check-label">
                                                {{ $item->name }}
                                                <small class="admin-muted">({{ $slotLabels[$item->slot] ?? $item->slot }} · {{ $item->price ?? config('avatar.default_prices.'.$item->rarity) }})</small>
                                            </span>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @empty
                        <p class="admin-muted mb-0">Nessun oggetto disponibile.</p>
                    @endforelse
                </div>
            </section>
        @endforeach

        <button type="submit" class="btn btn-primary btn-lg">{{ $event->exists ? 'Salva evento' : 'Crea evento' }}</button>
    </form>
@endsection
