@extends('layouts.admin')

@section('title', 'Riepilogo domande')
@section('kicker', 'Il Midalario')
@section('activeNav', 'midalario')
@section('page-title', 'Riepilogo domande')

@php
    $punti = fn ($v) => $v === null ? '—' : number_format($v / 100, 2, ',', '.');
    $secondi = fn ($ms) => $ms === null ? '—' : number_format($ms / 1000, 2, ',', '.') . 's';
@endphp

@section('content')
    <section class="admin-card mb-3">
        <div class="admin-card-header">
            <div>
                <h2 class="admin-section-title">{{ $quiz->title }}</h2>
                <p class="admin-muted mb-0">
                    {{ $summary->count() }} domande &middot; {{ $attemptsCount }} giocatori.
                    Le domande sono in ordine di inserimento: ogni giocatore le ha viste in un ordine diverso.
                </p>
            </div>
            <div class="admin-page-actions">
                <a href="{{ route('admin.midalario.monitor', $quiz) }}" class="btn btn-outline-secondary btn-sm">
                    Torna alla sala
                </a>
            </div>
        </div>

        @if ($attemptsCount === 0)
            <div class="admin-empty">
                <div>
                    <i class="bi bi-hourglass-split fs-1 d-block mb-2"></i>
                    <p class="mb-0">Nessuno ha ancora giocato: il riepilogo si riempie dopo l'avvio.</p>
                </div>
            </div>
        @endif
    </section>

    @if ($attemptsCount > 0)
        @foreach ($summary as $index => $item)
            <section class="admin-card mb-3">
                <div class="admin-card-header">
                    <div>
                        <h2 class="admin-section-title">
                            {{ $index + 1 }}. {{ $item['question']->question_text }}
                        </h2>
                        <p class="admin-muted mb-0">
                            Risposta corretta: <strong>{{ $item['correct_answer']?->answer_text ?? '—' }}</strong>
                            @if ($item['question']->image_path) &middot; <i class="bi bi-image"></i> immagine @endif
                            @if ($item['question']->audio_path || $item['question']->itunes_preview_url) &middot; <i class="bi bi-music-note-beamed"></i> audio @endif
                            @if ($item['question']->video_path) &middot; <i class="bi bi-camera-video"></i> video @endif
                        </p>
                    </div>
                </div>

                <div class="admin-card-body">
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <span class="badge bg-success">{{ $item['correct'] }} giuste</span>
                        <span class="badge bg-danger">{{ $item['wrong'] }} sbagliate</span>
                        <span class="badge bg-secondary">{{ $item['timeout'] }} tempo scaduto</span>
                        @if ($item['none'] > 0)
                            <span class="badge bg-light text-dark">{{ $item['none'] }} senza risposta</span>
                        @endif
                        <span class="badge bg-light text-dark">Tempo medio {{ $secondi($item['avg_time'] === null ? null : (int) round($item['avg_time'])) }}</span>
                    </div>

                    <div class="row g-2 mb-3">
                        @foreach ($item['choices'] as $choice)
                            @php $percent = $attemptsCount > 0 ? round($choice['count'] / $attemptsCount * 100) : 0; @endphp
                            <div class="col-12 col-md-6">
                                <div class="d-flex justify-content-between small">
                                    <span>
                                        @if ($choice['is_correct'])<i class="bi bi-check-circle-fill text-success"></i>@endif
                                        {{ $choice['text'] }}
                                    </span>
                                    <span class="admin-muted">{{ $choice['count'] }} ({{ $percent }}%)</span>
                                </div>
                                <div class="progress" style="height: 6px;">
                                    <div class="progress-bar {{ $choice['is_correct'] ? 'bg-success' : 'bg-danger' }}" style="width: {{ $percent }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="table-responsive">
                        <table class="table admin-table mb-0">
                            <thead>
                                <tr>
                                    <th>Giocatore</th>
                                    <th>Risposta data</th>
                                    <th>Esito</th>
                                    <th>Tempo</th>
                                    <th>Punti</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($item['rows'] as $row)
                                    <tr>
                                        <td>
                                            <a href="{{ route('admin.midalario.participants.answers', [$quiz, $row['user_id']]) }}">{{ $row['nickname'] }}</a>
                                        </td>
                                        <td>{{ $row['answer_text'] ?? '—' }}</td>
                                        <td>
                                            @switch($row['outcome'])
                                                @case('correct')<span class="badge bg-success">Corretta</span>@break
                                                @case('wrong')<span class="badge bg-danger">Sbagliata</span>@break
                                                @case('timeout')<span class="badge bg-secondary">Tempo scaduto</span>@break
                                                @default<span class="badge bg-light text-dark">Nessuna risposta</span>
                                            @endswitch
                                        </td>
                                        <td>{{ $secondi($row['time_taken']) }}</td>
                                        <td>{{ $punti($row['score']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        @endforeach
    @endif
@endsection
