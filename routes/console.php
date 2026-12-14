<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

$pruneExpiredCache = static function (): int {
    if (config('cache.default') !== 'database') {
        return 0;
    }

    $cacheTable = config('cache.stores.database.table', 'cache');
    if (! Schema::hasTable($cacheTable)) {
        return 0;
    }

    return DB::table($cacheTable)
        ->where('expiration', '<=', time())
        ->delete();
};

$pruneExpiredSessions = static function (): int {
    if (! Schema::hasTable('sessions')) {
        return 0;
    }

    $lifetimeSeconds = max(60, (int) config('session.lifetime', 30) * 60);

    return DB::table('sessions')
        ->where('last_activity', '<', now()->getTimestamp() - $lifetimeSeconds)
        ->delete();
};

// Comando reutilizable para depurar tablas sessions y cache (usado en arranque de contenedor Render Free y schedule)
Artisan::command('sigem:prune-db', function () use ($pruneExpiredCache, $pruneExpiredSessions): void {
    $sessionsDeleted = $pruneExpiredSessions();
    $cacheDeleted = $pruneExpiredCache();
    $this->info("Depuración completada: {$sessionsDeleted} sesiones y {$cacheDeleted} entradas de caché expiradas eliminadas.");
})->purpose('Elimina sesiones y entradas de caché expiradas en BD (MySQL / TiDB)');

// Limpieza diaria alineada a las 21:00 America/Mexico_City (complementada en docker/entrypoint.sh para Render Free)
Schedule::command('activitylog:clean')->dailyAt('21:00');
Schedule::command('auth:clear-resets')->dailyAt('21:00');

// Limpieza horaria de entradas expiradas en la tabla cache (evita crecimiento infinito por versionado, PK-02)
Schedule::call(static function () use ($pruneExpiredCache): void {
    $pruneExpiredCache();
})->name('sigem-cache-prune')->hourly();

// Limpieza diaria de entradas expiradas en tablas database de cache y sessions (TiDB / MySQL)
Schedule::call(static function () use ($pruneExpiredCache, $pruneExpiredSessions): void {
    $pruneExpiredSessions();
    $pruneExpiredCache();
})->name('sigem:prune-db-sessions-and-cache')->dailyAt('21:00');
