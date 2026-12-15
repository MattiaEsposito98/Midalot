@extends('layouts.admin')

@section('title', 'Email di annuncio')
@section('kicker', 'Il Midalario')
@section('page-title', 'Email di annuncio')

@section('content')
    @php
        $inizio = $quiz->midalario_scheduled_at?->locale('it');
        $statusLabels = ['pending' => 'In coda', 'sending' => 'In invio', 'done' => 'Inviato'];
    @endphp

    <section class="admin-card mb-3">
        <div class="admin-card-header">
            <div>
                <h2 class="admin-section-title">{{ $quiz->title }}</h2>
                <p class="admin-muted mb-0">
                    {{ $inizio ? \Illuminate\Support\Str::ucfirst($inizio->translatedFormat('l j F')) . ' alle ' . $inizio->format('H:i') : 'Orario non impostato' }}
                    · Premio: {{ $quiz->midalario_prize ?: 'non indicato' }}
                    (si cambia da <a href="{{ route('admin.midalario.edit', $quiz) }}">Modifica</a>)
                </p>
            </div>
            <div class="admin-page-actions">
                <a href="{{ route('admin.midalario.index') }}" class="btn btn-outline-secondary btn-sm">Torna a Il Midalario</a>
            </div>
        </div>
        <div class="admin-card-body">
            @if ($problem)
                <div class="alert alert-warning">{{ $problem }}</div>
            @endif

            <p class="mb-3">
                L'email arriverà a <strong>{{ $recipients }} utenti</strong>: tutti gli iscritti al sito con email confermata
                che non hanno disattivato gli annunci. Data, premio, "come funziona", pulsante per iscriversi e link per non ricevere più
                gli annunci sono già nel modello: qui scegli l'oggetto e il testo di apertura.
            </p>

            <div class="row g-4">
                <div class="col-lg-5">
                    <form id="announce-form" action="{{ route('admin.midalario.announce.store', $quiz) }}" method="POST">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label" for="subject">Oggetto</label>
                            <input class="form-control" id="subject" name="subject" maxlength="150" value="{{ $subject }}" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="body">Testo di apertura</label>
                            <textarea class="form-control" id="body" name="body" rows="8" maxlength="3000" required>{{ $body }}</textarea>
                            <small class="admin-muted">Una riga vuota separa i paragrafi. Il saluto "Ciao nickname," si aggiunge da solo.</small>
                        </div>

                        @if ($previous->isNotEmpty())
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" name="send_again" value="1" id="send_again">
                                <label class="form-check-label" for="send_again">Invia di nuovo (un annuncio per questo Midalario è già partito)</label>
                            </div>
                        @endif

                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-outline-secondary" id="refresh-preview">
                                <i class="bi bi-eye"></i> Aggiorna anteprima
                            </button>
                            <button type="submit" class="btn btn-outline-primary"
                                    formaction="{{ route('admin.midalario.announce.test', $quiz) }}">
                                <i class="bi bi-envelope"></i> Mandami una prova
                            </button>
                            <button type="submit" class="btn btn-primary" {{ $problem ? 'disabled' : '' }}
                                    onclick="return confirm('Inviare l\'email a {{ $recipients }} utenti? Non si può annullare.')">
                                <i class="bi bi-send"></i> Invia a {{ $recipients }} utenti
                            </button>
                        </div>
                    </form>

                    @if ($previous->isNotEmpty())
                        <h3 class="h6 mt-4">Invii per questo Midalario</h3>
                        <ul class="list-unstyled small admin-muted">
                            @foreach ($previous as $a)
                                <li>
                                    {{ $a->created_at->locale('it')->translatedFormat('j M H:i') }}
                                    · {{ $statusLabels[$a->status] ?? $a->status }}: {{ $a->sent }} su {{ $a->total }}
                                    @if ($a->failed) <span class="text-danger">({{ $a->failed }} non partite)</span> @endif
                                    @if ($a->sender) · da {{ $a->sender->nickname }} @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
                <div class="col-lg-7">
                    <label class="form-label">Anteprima</label>
                    <iframe id="preview" title="Anteprima dell'email" style="width:100%; height:760px; border:1px solid #dee2e6; border-radius:8px; background:#f4f6fb;"></iframe>
                </div>
            </div>
        </div>
    </section>

    <script>
        (function () {
            const form = document.getElementById('announce-form');
            const frame = document.getElementById('preview');
            let timer = null;

            // textContent: il messaggio non diventa mai HTML.
            const message = (text) => {
                const p = document.createElement('p');
                p.style.cssText = 'font-family:sans-serif;padding:16px';
                p.textContent = text;
                return p.outerHTML;
            };

            async function refresh() {
                const data = new FormData(form);
                try {
                    const res = await fetch(@json(route('admin.midalario.announce.preview', $quiz)), {
                        method: 'POST',
                        body: data,
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    if (res.ok) {
                        frame.srcdoc = await res.text();
                        return;
                    }
                    // Con Accept JSON un errore arriva come messaggio, non come pagina admin intera.
                    const errors = res.status === 422 ? Object.values((await res.json()).errors || {}).flat() : [];
                    frame.srcdoc = message(errors.length ? 'Anteprima non disponibile: ' + errors.join(' ') : 'Anteprima non disponibile: ricarica la pagina.');
                } catch (e) {
                    frame.srcdoc = message('Anteprima non disponibile.');
                }
            }

            document.getElementById('refresh-preview').addEventListener('click', refresh);
            form.addEventListener('input', () => {
                clearTimeout(timer);
                timer = setTimeout(refresh, 600);
            });
            refresh();
        })();
    </script>
@endsection
