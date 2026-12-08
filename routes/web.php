<?php

use App\Http\Controllers\HseController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

// Halaman Beranda Utama
Route::get('/', [HseController::class, 'beranda'])->name('beranda');

Route::get('/permit-entry', [HseController::class, 'permitEntry'])->name('permit-entry');
Route::get('/permit-entry/form', [HseController::class, 'permitEntryForm'])->name('permit-entry.form');
Route::post('/permit-entry/store', [HseController::class, 'permitEntryStore'])->name('permit-entry.store');
Route::delete('/permit-entry/delete/{id}', [HseController::class, 'permitEntryDelete'])->name('permit-entry.delete');
Route::get('/permit-work', [HseController::class, 'permitWork'])->name('permit-work');
Route::get('/permit-work/form', [HseController::class, 'permitWorkForm'])->name('permit-work.form');
Route::post('/permit-work/store', [HseController::class, 'permitWorkStore'])->name('permit-work.store');
Route::delete('/permit-work/delete/{id}', [HseController::class, 'permitWorkDelete'])->name('permit-work.delete');

Route::get('/test-sheet', function () {
    $hse = app(HseController::class);
    $records = $hse->readPrycamRecords();
    return response()->json([
        'status' => 'connected',
        'build' => 'v_prycam_seed_352',
        'prycam_records_count' => count($records),
        'storage_exists' => file_exists(storage_path('app/prycam_kwh.json')),
        'seed_exists' => file_exists(database_path('data/prycam_kwh.json')),
    ]);
});
Route::get('/api/records', [HseController::class, 'apiRecords'])->name('api.records');

// Monitoring Konsumsi kWh
Route::get('/konsumsi-listrik', [HseController::class, 'monitorKwh'])->name('konsumsi-listrik');

// Monitoring Checklist Forklift
Route::get('/checklist-forklift', [HseController::class, 'monitorForklift'])->name('checklist-forklift');
Route::get('/api/forklift', [HseController::class, 'apiForklift'])->name('api.forklift');

// Monitoring Data Kendaraan
Route::get('/registrasi-kendaraan', [HseController::class, 'vehicleMonitoring'])->name('registrasi-kendaraan');

// ── Alias URLs /monitor/* ───────────────────────────────────────
Route::get('/monitor/kwh', function () {
    return redirect()->route('konsumsi-listrik');
})->name('monitor-kwh');

Route::get('/monitor/forklift', function () {
    return redirect()->route('checklist-forklift');
})->name('monitor-forklift');

Route::get('/monitor/kendaraan', function () {
    return redirect()->route('registrasi-kendaraan');
})->name('monitor-kendaraan');

Route::get('/monitor/permit-work', function () {
    return redirect()->route('permit-work');
})->name('monitor-permit-work');

Route::get('/dashboard', [HseController::class, 'index'])->name('dashboard');
Route::post('/dashboard/reset', [HseController::class, 'reset'])->name('hse.reset');
Route::get('/hse-form', [HseController::class, 'form'])->name('hse.form');
Route::post('/monitoring/store', [HseController::class, 'store'])->name('monitoring.store');
Route::post('/hse-form', [HseController::class, 'store'])->name('hse.store');
Route::post('/vehicle-store', [HseController::class, 'vehicleStore'])->name('vehicle.store');
Route::delete('/monitoring/delete/{id}', [HseController::class, 'deleteSessionData'])->name('monitoring.delete');

// ── Vehicle API & Webhook ───────────────────────────────────────
Route::get('/api/vehicles', [HseController::class, 'apiVehicles'])->name('api.vehicles');
Route::post('/api/vehicle-webhook', [HseController::class, 'vehicleWebhook'])->name('api.vehicle-webhook');
Route::get('/vehicle-refresh', [HseController::class, 'vehicleRefresh'])->name('vehicle.refresh');

// ── Permit to Work API ──────────────────────────────────────────
Route::get('/api/permit-work', [HseController::class, 'apiPermitWork'])->name('api.permit-work');

// ── Background / Manual Parallel Sync API ───────────────────────
Route::get('/api/sync', [HseController::class, 'apiSync'])->name('api.sync');

