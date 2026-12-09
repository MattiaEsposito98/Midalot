@extends('layouts.admin')

@section('title', 'Profili Midalot')
@section('kicker', 'Statistiche')
@section('page-title', 'Profili gestiti da Midalot')

@section('content')
    @php
        $pts = fn ($n) => number_format($n / 100, 2, ',', '.');
        $kinds = [
            'login' => 'Bonus giornaliero', 'oneshot' => 'One Shot', 'minigioco' => 'Minigioco', 'training' => 'Training',
            'challenge' => 'Sfida', 'avatar' => 'Avatar', 'shop' => 'Negozio', 'portrait' => 'Ritratto',
        ];
        $statusLabel = ['done' => 'fatto', 'skipped' => 'saltato', 'failed' => 'fallito', 'pending' => 'in agenda', 'waiting' => 'in attesa'];
        $statusBadge = ['done' => 'bg-success', 'skipped' => 'bg-secondary', 'failed' => 'bg-danger', 'pending' => 'bg-info text-dark', 'waiting' => 'bg-warning text-dark'];
    @endphp

    <p class="admin-muted">
        Profili che giocano dalle stesse API degli utenti e compaiono nelle classifiche, ma sono esclusi da premi, badge ed email
        (Regolamento art. 4.6). I punti salgono solo giocando; prima di ogni partita che conta il bot controlla di essere sotto
        l'utente vero nella sua posizione limite del mese, altrimenti rimanda. Solo gli admin vedono questa pagina.
    </p>

    @if (! $enabled)
        <div class="alert alert-warning">
            <i class="bi bi-pause-circle"></i>
            Il motore è <strong>spento</strong> (<code>BOTS_ENABLED=false</code> nel file <code>.env</code> del server): i bot non giocano.
            Si accende mettendo <code>BOTS_ENABLED=true</code> e svuotando la cache della configurazione.
        </div>
    @endif

    @if ($bots->isEmpty())
        <section class="admin-card">
            <div class="admin-card-body">
                Nessun profilo creato. Dal server: <code>php artisan app:bots-create &lt;nickname&gt; scarso|medio|forte --city="Napoli"</code>
            </div>
        </section>
    @endif

    @foreach ($bots as $b)
        @php $u = $b['user']; @endphp
        <section class="admin-card mb-3">
            <div class="admin-card-header d-flex align-items-center gap-3 flex-wrap">
                @if ($u->avatar_url)
                    <img src="{{ $u->avatar_url }}" alt="" width="48" height="48" class="rounded-circle border">
                @else
                    <span class="rounded-circle border d-inline-flex align-items-center justify-content-center" style="width:48px;height:48px"><i class="bi bi-person"></i></span>
                @endif
                <div class="me-auto">
                    <h2 class="admin-section-title mb-0">
                        {{ $u->nickname }}
                        <span class="badge bg-secondary">{{ $u->bot_profile ?? 'senza profilo' }}</span>
                        @if ($u->bot_paused_at)
                            <span class="badge bg-warning text-dark">in pausa dal {{ $u->bot_paused_at->format('d/m H:i') }}</span>
                        @endif
                    </h2>
                    <p class="admin-muted mb-0">
                        Livello {{ $b['level'] }} · {{ number_format($u->xp_total ?? 0, 0, ',', '.') }} XP · {{ number_format($u->coins ?? 0, 0, ',', '.') }} monete
                        · iscritto il {{ $u->created_at?->format('d/m/Y') }}
                    </p>
                </div>
                <form method="POST" action="{{ route('admin.bots.toggle-pause', $u) }}">
                    @csrf
                    @method('PATCH')
                    <button class="btn btn-sm {{ $u->bot_paused_at ? 'btn-success' : 'btn-outline-warning' }}">
                        <i class="bi {{ $u->bot_paused_at ? 'bi-play-fill' : 'bi-pause-fill' }}"></i>
                        {{ $u->bot_paused_at ? 'Riattiva' : 'Metti in pausa' }}
                    </button>
                </form>
            </div>
            <div class="admin-card-body">
                <div class="admin-stat-grid mb-3">
                    <div class="admin-stat-card">
                        <i class="bi bi-calendar-month"></i>
                        <span>Mese: punti e posizione</span>
                        <strong>{{ $pts($b['month_points']) }} <small class="text-muted">{{ $b['month_position'] ? $b['month_position'].'°' : ($b['month_points'] > 0 ? 'oltre il 50°' : '-') }}</small></strong>
                    </div>
                    <div class="admin-stat-card">
                        <i class="bi bi-people"></i>
                        <span>Utenti veri davanti nel mese</span>
                        <strong>{{ $b['humans_ahead'] }}</strong>
                    </div>
                    <div class="admin-stat-card">
                        <i class="bi bi-calendar-week"></i>
                        <span>Settimana: punti e posizione</span>
                        <strong>{{ $pts($b['week_points']) }} <small class="text-muted">{{ $b['week_position'] ? $b['week_position'].'°' : '-' }}</small></strong>
                    </div>
                    <div class="admin-stat-card">
                        <i class="bi bi-sliders"></i>
                        <span>Limite del mese (taratura)</span>
                        <strong>
                            {{ $b['ceiling'] === null ? 'nessuno' : $pts($b['ceiling']) }}
                            @if ($b['in_band'])
                                <small class="text-warning">raggiunto: rimanda le partite</small>
                            @endif
                        </strong>
                    </div>
                    <div class="admin-stat-card">
                        <i class="bi bi-image"></i>
                        <span>Ritratto</span>
                        <strong>
                            @if ($b['portrait_waiting'])
                                <small class="text-warning">da aggiornare</small>
                            @else
                                {{ $u->avatar_url ? 'ok' : 'manca' }}
                            @endif
                        </strong>
                    </div>
                    <div class="admin-stat-card">
                        <i class="bi bi-exclamation-triangle"></i>
                        <span>Azioni fallite (7 giorni)</span>
                        <strong class="{{ $b['failed_week'] > 0 ? 'text-danger' : '' }}">{{ $b['failed_week'] }}</strong>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-lg-5">
                        <h3 class="h6">Prossime azioni</h3>
                        <ul class="list-unstyled small mb-0">
                            @forelse ($b['next'] as $a)
                                <li class="mb-1">
                                    <span class="text-muted">{{ $a->scheduled_at->locale('it')->translatedFormat('D d/m H:i') }}</span>
                                    · {{ $kinds[$a->kind] ?? $a->kind }}{{ $a->target_id && ! in_array($a->kind, ['login']) ? ' #'.$a->target_id : '' }}
                                    @if ($a->note)
                                        <span class="text-muted">({{ $a->note }})</span>
                                    @endif
                                </li>
                            @empty
                                <li class="text-muted">Niente in agenda.</li>
                            @endforelse
                        </ul>
                    </div>
                    <div class="col-lg-7">
                        <h3 class="h6">Ultime azioni</h3>
                        <div class="table-responsive">
                            <table class="table admin-table table-sm mb-0">
                                <tbody>
                                    @forelse ($b['recent'] as $a)
                                        <tr>
                                            <td class="text-muted text-nowrap">{{ $a->done_at?->format('d/m H:i') }}</td>
                                            <td>{{ $kinds[$a->kind] ?? $a->kind }}{{ $a->target_id && ! in_array($a->kind, ['login', 'shop']) ? ' #'.$a->target_id : '' }}</td>
                                            <td><span class="badge {{ $statusBadge[$a->status] ?? 'bg-light text-dark' }}">{{ $statusLabel[$a->status] ?? $a->status }}</span></td>
                                            <td class="text-end text-nowrap">{{ $a->score !== null && in_array($a->kind, ['oneshot', 'minigioco', 'challenge', 'training', 'login']) ? $pts($a->score) : '' }}</td>
                                            <td class="small text-muted">{{ \Illuminate\Support\Str::limit($a->note ?? "", 60) }}</td>
                                        </tr>
                                    @empty
                                        <tr><td class="text-muted">Ancora nessuna azione.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    @endforeach

    <section class="admin-card">
        <div class="admin-card-header">
            <h2 class="admin-section-title">Profili e comandi</h2>
        </div>
        <div class="admin-card-body small">
            <div class="table-responsive">
                <table class="table admin-table table-sm">
                    <thead>
                        <tr><th>Profilo</th><th>Risposte giuste</th><th>Minigiochi</th><th>Bonus login</th><th>Giochi giocati</th><th>Limite nel mese</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($profiles as $name => $p)
                            <tr>
                                <td>{{ $name }}</td>
                                <td>{{ round($p['p_correct'] * 100) }}%</td>
                                <td>{{ round(($p['p_minigioco'] ?? $p['p_correct']) * 100) }}%</td>
                                <td>{{ round($p['login_prob'] * 100) }}% dei giorni</td>
                                <td>{{ round($p['game_quota'] * 100) }}%</td>
                                <td>sotto il {{ $p['cap_rank'] }}° utente vero{{ $p['cap_rank_quiet'] != $p['cap_rank'] ? ' ('.$p['cap_rank_quiet'].'° se gli attivi sono meno di 5)' : '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mb-1">Valori in <code>config/bots.php</code>. Comandi dal server:</p>
            <ul class="mb-0">
                <li><code>php artisan app:bots-create &lt;nickname&gt; scarso|medio|forte --city="..."</code> crea un profilo</li>
                <li><code>php artisan app:bots-tick --force</code> fa un giro del motore a mano</li>
                <li><code>php artisan app:bots-portrait</code> elenca i ritratti da aggiornare (lo script e' in <code>scripts/bot-portrait.mjs</code>)</li>
                <li><code>php artisan app:create-organized-challenges --with-bots</code> sfide organizzate con un bot per stanza</li>
            </ul>
        </div>
    </section>
@endsection
