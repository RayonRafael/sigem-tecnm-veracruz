<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

// Limpieza diaria alineada a las 21:00 America/Mexico_City (complementada en docker/entrypoint.sh para Render Free)
Schedule::command('activitylog:clean')->dailyAt('21:00');
Schedule::command('auth:clear-resets')->dailyAt('21:00');

// Limpieza horaria de entradas expiradas en la tabla cache (evita crecimiento infinito por versionado, PK-02)
Schedule::call(static function (): void {
    if (config('cache.default') === 'database' && Schema::hasTable(config('cache.stores.database.table', 'cache'))) {
        DB::table(config('cache.stores.database.table', 'cache'))
            ->where('expiration', '<=', time())
            ->delete();
    }
})->name('sigem-cache-prune')->hourly();

// Limpieza diaria de entradas expiradas en tablas database de cache y sessions (TiDB / MySQL)
Schedule::call(static function (): void {
    if (Schema::hasTable('sessions')) {
        $lifetimeSeconds = max(60, (int) config('session.lifetime', 30) * 60);
        DB::table('sessions')
            ->where('last_activity', '<', now()->getTimestamp() - $lifetimeSeconds)
            ->delete();
    }

    if (config('cache.default') === 'database' && Schema::hasTable(config('cache.stores.database.table', 'cache'))) {
        DB::table(config('cache.stores.database.table', 'cache'))
            ->where('expiration', '<=', now()->getTimestamp())
            ->delete();
    }
})->name('sigem:prune-db-sessions-and-cache')->dailyAt('21:00');
