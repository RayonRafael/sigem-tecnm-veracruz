<?php

use App\Http\Controllers\ReportesController;
use App\Http\Controllers\SigemPdfController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('landing');
});

Route::get('/reportes/export/{tipo}', [ReportesController::class, 'export'])
    ->middleware(['auth', 'active'])
    ->name('reportes.export');

Route::get('/reportes/pdf/{tipo}/{id}', [ReportesController::class, 'pdf'])
    ->middleware(['auth', 'active'])
    ->name('reportes.pdf');

Route::get('/sigem/pdf/baja/{inventario}', [SigemPdfController::class, 'formatoBaja'])
    ->middleware(['auth', 'active'])
    ->name('sigem.pdf.baja');

Route::get('/sigem/pdf/cambio-area/{inventario}', [SigemPdfController::class, 'cambioArea'])
    ->middleware(['auth', 'active'])
    ->name('pdf.cambio.area');

Route::get('/sigem/pdf/cambio-area-sigem/{inventario}', [SigemPdfController::class, 'cambioArea'])
    ->middleware(['auth', 'active'])
    ->name('sigem.pdf.cambio-area');
