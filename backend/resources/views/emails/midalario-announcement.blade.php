@extends('emails.layouts.base')

@section('content')
    @php
        $inizio = $quiz->midalario_scheduled_at?->locale('it');
        $giorno = $inizio ? \Illuminate\Support\Str::ucfirst($inizio->translatedFormat('l j F')) : null;
        $ora = $inizio?->format('H:i');
    @endphp

    <p style="text-align:center; color:#8a6d00; font-size:12px; text-transform:uppercase; letter-spacing:1px; margin:0 0 6px;">
        Il Midalario · quiz live
    </p>
    <h2 style="text-align:center; color:#1e293b; margin:0 0 18px; font-size:22px; line-height:1.3;">
        {{ $quiz->title }}
    </h2>

    <p style="color:#475569; margin:0 0 10px;">Ciao {{ $nickname }},</p>
    @foreach (preg_split("/\n\s*\n/", trim($intro)) as $paragraph)
        <p style="color:#475569; line-height:1.6; margin:0 0 12px;">{!! nl2br(e($paragraph)) !!}</p>
    @endforeach

    @if ($giorno)
        <div style="text-align:center; background:#fff8e1; border:1px solid #ffe08a; border-radius:10px; padding:14px; margin:20px 0 12px;">
            <div style="font-size:12px; color:#8a6d00; text-transform:uppercase; letter-spacing:1px;">Quando</div>
            <div style="font-size:20px; font-weight:bold; color:#1e293b; margin-top:4px;">{{ $giorno }} alle {{ $ora }}</div>
        </div>
    @endif

    @if ($quiz->midalario_prize)
        <div style="text-align:center; background:#ecfdf5; border:1px solid #a7f3d0; border-radius:10px; padding:14px; margin:0 0 20px;">
            <div style="font-size:12px; color:#047857; text-transform:uppercase; letter-spacing:1px;">Premio per il primo in classifica</div>
            <div style="font-size:18px; font-weight:bold; color:#1e293b; margin-top:4px;">🏆 {{ $quiz->midalario_prize }}</div>
        </div>
    @endif

    <p style="color:#1e293b; font-weight:bold; margin:20px 0 8px;">Come funziona</p>
    <ol style="color:#475569; padding-left:20px; line-height:1.6; margin:0 0 8px;">
        <li><strong>Iscriviti</strong> dal pulsante qui sotto: le iscrizioni si chiudono poco prima dell'inizio.</li>
        @if ($giorno)
            <li><strong>{{ $giorno }}, qualche minuto prima delle {{ $ora }}</strong>, entra nella sala d'attesa e tieni la pagina aperta.</li>
        @else
            <li><strong>Il giorno della sfida</strong>, entra nella sala d'attesa qualche minuto prima e tieni la pagina aperta.</li>
        @endif
        <li><strong>Non devi fare altro</strong>: quando il quiz parte, le domande compaiono da sole sullo schermo. Rispondi giusto e in fretta per salire in classifica.</li>
    </ol>
    <p style="color:#94a3b8; font-size:12px; margin:0 0 4px;">Un'ora prima ti mandiamo anche un promemoria, se sei iscritto.</p>

    <div style="text-align:center; margin:28px 0;">
        <a href="{{ $joinUrl }}" target="_blank"
            style="display:inline-block; background:#6366f1; color:#ffffff; padding:14px 26px; border-radius:8px; text-decoration:none; font-weight:bold;">
            Iscriviti al Midalario
        </a>
    </div>

    <p style="text-align:center; color:#94a3b8; font-size:11px; line-height:1.5; margin:0;">
        Ricevi questa email perché sei iscritto a Midalot.
        @if ($quiz->midalario_prize)
            Regolamento su midalot.live/regolamento. Il premio non è sponsorizzato né associato ad Amazon o ad altri marchi citati.
        @endif
        <br>
        <a href="{{ $unsubscribeUrl }}" style="color:#94a3b8;">Non voglio più ricevere gli annunci dei Midalario</a>
    </p>
@endsection
