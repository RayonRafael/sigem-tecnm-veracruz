<?php

use App\Http\Controllers\ReportesController;
use App\Http\Controllers\SigemPdfController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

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
