<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\HandleCors;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )

    ->withSchedule(function (Schedule $schedule) {
        // Il giorno 1 di ogni mese assegna il badge "vincitore" per il mese appena concluso.
        $schedule->command('app:assign-monthly-badges')->monthlyOn(1, '00:10');

        // Promemoria email agli iscritti un'ora prima dell'inizio di ogni Midalario.
        $schedule->command('app:send-midalario-reminders')->everyMinute()->withoutOverlapping();

        // Email di annuncio dei Midalario, a lotti di 30 al minuto.
        $schedule->command('app:send-midalario-announcements')->everyMinute()->withoutOverlapping();

        // Monete regalo all'inizio degli eventi del negozio (una sola volta per evento).
        $schedule->command('app:send-shop-event-gifts')->everyMinute()->withoutOverlapping();

        // Backup dei file caricati (public/storage) ogni domenica notte: tiene gli ultimi 4.
        $schedule->command('app:backup-uploads --keep=4')->weeklyOn(0, '03:30')->withoutOverlapping();

        // Profili gestiti da Midalot: agenda e partite (fermo finche' BOTS_ENABLED=false).
        $schedule->command('app:bots-tick')->everyTenMinutes()->withoutOverlapping();
    })

    ->withMiddleware(function (Middleware $middleware) {

        // 👇 abilita CORS
        $middleware->prepend(HandleCors::class);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        $middleware->alias([
            'admin' => \App\Http\Middleware\AdminMiddleware::class,
        ]);
    })

    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
