<?php

use App\Http\Controllers\ReportesController;
use App\Http\Controllers\SigemPdfController;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

Route::view('/', 'landing')->name('landing');

Route::get('/health', function () {
    try {
        DB::select('SELECT 1');

        return response()->json([
            'status' => 'ok',
            'db' => 'ok',
        ]);
    } catch (\Throwable $e) {
        Log::error('Health check fallo de conexion a BD: '.$e->getMessage());

        return response()->json([
            'status' => 'error',
            'db' => 'unavailable',
        ], 503);
    }
})->name('health');

Route::post('/session/keep-alive', function () {
    return response()->noContent();
})->middleware(['auth', 'active', 'throttle:30,1'])->name('session.keep-alive');

Route::get('/reportes/export/{tipo}', [ReportesController::class, 'export'])
    ->middleware(['auth', 'active', 'throttle:20,1'])
    ->name('reportes.export');

Route::get('/reportes/pdf/{tipo}/{id}', [ReportesController::class, 'pdf'])
    ->middleware(['auth', 'active', 'throttle:20,1'])
    ->name('reportes.pdf');

Route::get('/sigem/pdf/baja/{inventario}', [SigemPdfController::class, 'formatoBaja'])
    ->middleware(['auth', 'active', 'throttle:20,1'])
    ->name('sigem.pdf.baja');

Route::get('/sigem/pdf/cambio-area/{inventario}', [SigemPdfController::class, 'cambioArea'])
    ->middleware(['auth', 'active', 'throttle:20,1'])
    ->name('pdf.cambio.area');

Route::get('/sigem/pdf/cambio-area-sigem/{inventario}', [SigemPdfController::class, 'cambioArea'])
    ->middleware(['auth', 'active', 'throttle:20,1'])
    ->name('sigem.pdf.cambio-area');

// TEMPORAL: Ejecutar migraciones pendientes en Render sin Shell (eliminar tras ejecutar)
Route::get('/migrate-now-{secret}', function (string $secret) {
    if (! hash_equals('sigem2026fix', $secret)) {
        abort(404);
    }

    $results = [];

    $results[] = Schema::hasTable('tipo_receptor')
        ? 'tipo_receptor: ya existe ✅'
        : 'tipo_receptor: NO existe → ejecutando migración...';

    $results[] = Schema::hasTable('notifications')
        ? 'notifications: ya existe ✅'
        : 'notifications: NO existe → ejecutando migración...';

    try {
        Artisan::call('migrate', ['--force' => true]);
        $results[] = 'migrate output: ' . trim(Artisan::output());
    } catch (\Throwable $e) {
        Log::error('Error en ruta temporal migrate-now: ' . $e->getMessage());
        $results[] = 'ERROR en migrate: ' . $e->getMessage();
    }

    $results[] = 'tipo_receptor después: ' . (Schema::hasTable('tipo_receptor') ? 'CREADA ✅' : 'FALTA ❌');
    $results[] = 'notifications después: ' . (Schema::hasTable('notifications') ? 'CREADA ✅' : 'FALTA ❌');

    return response()->json($results, 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
})->middleware('throttle:10,1')->name('migrate.now');
