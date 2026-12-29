@extends('layouts.admin')

@section('title', 'Percorso visitatori')
@section('kicker', 'Statistiche')
@section('page-title', 'Percorso visitatori')

@section('content')
    @php
        $fmt = fn ($n) => number_format($n, 0, ',', '.');
        $pct = fn ($a, $b) => $b > 0 ? number_format($a / $b * 100, 1, ',', '.') . '%' : '—';
        $diff = function ($now, $before) {
            if ($before == 0) {
                return $now > 0 ? ['nuovo', 'text-success'] : ['—', 'text-muted'];
            }
            $d = ($now - $before) / $before * 100;
            return [($d >= 0 ? '+' : '') . number_format($d, 0, ',', '.') . '%', $d >= 0 ? 'text-success' : 'text-danger'];
        };
        $range = fn ($a, $b) => $a->locale('it')->translatedFormat('j M') . ' – ' . $b->locale('it')->translatedFormat('j M Y');
        $visits = $current['visita'];

        // Il percorso, passaggio per passaggio, con i dati presi dal database dove esistono.
        $steps = [
            ['Visite al sito', $current['visita'], $previous['visita'], 'Una per scheda del browser aperta sul sito.'],
            ['Training iniziati da ospite', $current['training_ospite_inizio'], $previous['training_ospite_inizio'], 'Partite di Training avviate senza account.'],
            ['Training finiti da ospite', $current['training_ospite_fine'], $previous['training_ospite_fine'], 'Partite da ospite arrivate alla fine.'],
            ['Pagina di registrazione aperta', $current['registrazione_aperta'], $previous['registrazione_aperta'], 'Visite che arrivano al modulo di iscrizione.'],
            ['Iscrizioni', $signups['current'], $signups['previous'], 'Nuovi account (dal database).'],
            ['Email confermate', $verified['current'], $verified['previous'], 'Nuovi account con email verificata.'],
        ];
    @endphp

    <p class="admin-muted">
        Conteggi anonimi del percorso di chi visita il sito: <strong>niente cookie, niente IP, niente dati personali</strong>,
        quindi valgono anche per chi rifiuta il banner (a differenza di Google Analytics). Ogni passaggio si conta una volta per scheda del browser.
        @if ($firstDay)
            Dati raccolti dal {{ $firstDay->locale('it')->translatedFormat('j F Y') }}.
        @else
            Nessun dato ancora raccolto.
        @endif
    </p>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <span class="admin-muted">Periodo:</span>
        @foreach ($periods as $p)
            <a href="{{ route('admin.funnel.index', ['giorni' => $p]) }}"
               class="btn btn-sm {{ $p === $days ? 'btn-primary' : 'btn-outline-secondary' }}">Ultimi {{ $p }} giorni</a>
        @endforeach
        <span class="admin-muted small ms-2">{{ $range($start, $end) }}, confrontati con {{ $range($prevStart, $prevEnd) }}</span>
    </div>

    <section class="admin-card mb-3">
        <div class="admin-card-header">
            <div>
                <h2 class="admin-section-title">Dalla visita all'iscrizione</h2>
                <p class="admin-muted mb-0">La colonna "su 100 visite" dice quante visite arrivano a quel passaggio.</p>
            </div>
        </div>
        <div class="admin-card-body">
            <div class="table-responsive">
                <table class="table admin-table mb-0">
                    <thead>
                        <tr>
                            <th>Passaggio</th>
                            <th class="text-end">Periodo</th>
                            <th class="text-end">Su 100 visite</th>
                            <th class="text-end">Periodo prima</th>
                            <th class="text-end">Variazione</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($steps as [$label, $now, $before, $help])
                            @php [$dTxt, $dCls] = $diff($now, $before); @endphp
                            <tr>
                                <td>{{ $label }}<div class="admin-muted small">{{ $help }}</div></td>
                                <td class="text-end fw-bold">{{ $fmt($now) }}</td>
                                <td class="text-end">{{ $pct($now, $visits) }}</td>
                                <td class="text-end">{{ $fmt($before) }}</td>
                                <td class="text-end {{ $dCls }}">{{ $dTxt }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="admin-muted small mt-2 mb-0">
                Training finiti su iniziati: <strong>{{ $pct($current['training_ospite_fine'], $current['training_ospite_inizio']) }}</strong>.
                Iscrizioni su pagine di registrazione aperte: <strong>{{ $pct($signups['current'], $current['registrazione_aperta']) }}</strong>.
            </p>
        </div>
    </section>

    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <section class="admin-card h-100">
                <div class="admin-card-header">
                    <div>
                        <h2 class="admin-section-title">Ruota dei nomi</h2>
                        <p class="admin-muted mb-0">Quante visite la aprono e quante la usano davvero.</p>
                    </div>
                </div>
                <div class="admin-card-body">
                    <table class="table admin-table mb-0">
                        <tbody>
                            @foreach (['ruota_vista' => 'Aperture della pagina', 'ruota_usata' => 'Visite in cui è stata girata'] as $ev => $label)
                                @php [$dTxt, $dCls] = $diff($current[$ev], $previous[$ev]); @endphp
                                <tr>
                                    <td>{{ $label }}</td>
                                    <td class="text-end fw-bold">{{ $fmt($current[$ev]) }}</td>
                                    <td class="text-end admin-muted">prima {{ $fmt($previous[$ev]) }}</td>
                                    <td class="text-end {{ $dCls }}">{{ $dTxt }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <div class="col-lg-6">
            <section class="admin-card h-100">
                <div class="admin-card-header">
                    <div>
                        <h2 class="admin-section-title">Da dove arrivano le visite</h2>
                        <p class="admin-muted mb-0">Origine della visita: link con utm o sito di provenienza.</p>
                    </div>
                </div>
                <div class="admin-card-body">
                    @if ($sources->isEmpty())
                        <p class="admin-muted mb-0">Nessuna visita nel periodo.</p>
                    @else
                        <table class="table admin-table mb-0">
                            <tbody>
                                @foreach ($sources as $s)
                                    <tr>
                                        <td>{{ $s->source !== '' ? $s->source : 'Diretta o sconosciuta' }}</td>
                                        <td class="text-end fw-bold">{{ $fmt($s->total) }}</td>
                                        <td class="text-end admin-muted">{{ $pct($s->total, $visits) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            </section>
        </div>
    </div>

    <section class="admin-card mb-3">
        <div class="admin-card-header">
            <div>
                <h2 class="admin-section-title">Annuncio Dimora3D in Home</h2>
                <p class="admin-muted mb-0">Admin e utenti del team non sono contati. Chi arriva davvero su Dimora3D si vede nel suo pannello, alla voce "Midalot".</p>
            </div>
        </div>
        <div class="admin-card-body">
            <div class="table-responsive">
                <table class="table admin-table mb-0">
                    <thead>
                        <tr>
                            <th>Chi</th>
                            <th class="text-end">Visto</th>
                            <th class="text-end">Click</th>
                            <th class="text-end">Click su 100 visti</th>
                            <th class="text-end">Nascosto</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (['ospite' => 'Ospiti', 'utente' => 'Utenti collegati'] as $who => $label)
                            @php
                                $seen = $promo['dimora3d_vista'][$who] ?? 0;
                                $clicks = $promo['dimora3d_click'][$who] ?? 0;
                            @endphp
                            <tr>
                                <td>{{ $label }}</td>
                                <td class="text-end">{{ $fmt($seen) }}</td>
                                <td class="text-end fw-bold">{{ $fmt($clicks) }}</td>
                                <td class="text-end">{{ $pct($clicks, $seen) }}</td>
                                <td class="text-end">{{ $fmt($promo['dimora3d_chiusa'][$who] ?? 0) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($promoUsers->isNotEmpty())
                <h3 class="h6 mt-4">Utenti che l'hanno cliccato o nascosto <span class="admin-muted small">(da sempre, ultimi 100)</span></h3>
                <div class="table-responsive">
                    <table class="table admin-table mb-0">
                        <thead>
                            <tr>
                                <th>Utente</th>
                                <th class="text-end">Click</th>
                                <th>Ultimo click</th>
                                <th>Ultima volta nascosto</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($promoUsers as $p)
                                <tr>
                                    <td>{{ $p->user->nickname }}</td>
                                    <td class="text-end fw-bold">{{ $fmt($p->clicks) }}</td>
                                    <td>{{ $p->last_clicked_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                    <td>{{ $p->closed_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>

    <section class="admin-card">
        <div class="admin-card-header">
            <div>
                <h2 class="admin-section-title">Giorno per giorno</h2>
            </div>
        </div>
        <div class="admin-card-body">
            @if (empty($daily))
                <p class="admin-muted mb-0">Nessun dato nel periodo.</p>
            @else
                <div class="table-responsive">
                    <table class="table admin-table mb-0">
                        <thead>
                            <tr>
                                <th>Giorno</th>
                                <th class="text-end">Visite</th>
                                <th class="text-end">Ruota aperta</th>
                                <th class="text-end">Ruota girata</th>
                                <th class="text-end">Training ospite iniziati</th>
                                <th class="text-end">Training ospite finiti</th>
                                <th class="text-end">Registrazione aperta</th>
                                <th class="text-end">Iscrizioni inviate</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($daily as $day => $row)
                                <tr>
                                    <td>{{ \Illuminate\Support\Carbon::parse($day)->locale('it')->translatedFormat('D j M') }}</td>
                                    @foreach (['visita', 'ruota_vista', 'ruota_usata', 'training_ospite_inizio', 'training_ospite_fine', 'registrazione_aperta', 'iscrizione'] as $ev)
                                        <td class="text-end">{{ $fmt($row[$ev] ?? 0) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>
@endsection
