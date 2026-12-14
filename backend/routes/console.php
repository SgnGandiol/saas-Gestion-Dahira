<?php

use App\Console\Commands\SendScheduledReminders;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Rappels automatiques de tours (24h / 2h avant) — voir BLOC P (TASKS.md)
Schedule::command(SendScheduledReminders::class)->everyFifteenMinutes();

// Appareils membres inutilisés depuis 90 jours : déconnectés
Schedule::command('members:revoke-idle-devices')->dailyAt('03:30');
