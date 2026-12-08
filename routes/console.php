<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

// Limpieza diaria alineada a las 21:00 America/Mexico_City (03:00 UTC, cron en render.yaml)
Schedule::command('activitylog:clean')->dailyAt('21:00');
Schedule::command('auth:clear-resets')->dailyAt('21:00');

// Limpieza diaria de entradas expiradas en tablas database de cache y sessions (TiDB / MySQL)
Schedule::call(static function (): void {
    if (Schema::hasTable('sessions')) {
        $lifetimeSeconds = max(60, (int) config('session.lifetime', 30) * 60);
        DB::table('sessions')
            ->where('last_activity', '<', now()->getTimestamp() - $lifetimeSeconds)
            ->delete();
    }

    if (config('cache.default') === 'database' && Schema::hasTable('cache')) {
        DB::table('cache')
            ->where('expiration', '<', now()->getTimestamp())
            ->delete();
    }
})->name('sigem:prune-db-sessions-and-cache')->dailyAt('21:00');
