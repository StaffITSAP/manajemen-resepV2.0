<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ProduksiPrintController;
use App\Http\Controllers\PurchaseRequisitionPrintController;
use App\Http\Controllers\JobCostingPrintController;
use App\Jobs\SyncAccurateItemsJob;
use App\Http\Controllers\Accurate\ItemAdjustmentTemplateController;


Route::get('/', function () {
    return redirect('/admin');
});
Route::middleware(['web', 'auth']) // sesuaikan middleware panelmu
    ->get('/admin/produksi/{record}/print', [ProduksiPrintController::class, 'show'])
    ->name('produksi.print');
Route::middleware(['web', 'auth'])
    ->get('/admin/purchase-requisitions/{record}/print', [PurchaseRequisitionPrintController::class, 'show'])
    ->name('purchase-requisitions.print');
Route::middleware(['web', 'auth'])
    ->get('/admin/job-costings/{record}/print', [JobCostingPrintController::class, 'show'])
    ->name('job-costings.print');
Route::post('/accurate/items/sync', function () {
    SyncAccurateItemsJob::dispatch(); // atau ->dispatchSync() bila mau langsung
    return response()->json(['ok' => true]);
})->name('accurate.items.sync');
Route::get('/templates/item-adjustment', ItemAdjustmentTemplateController::class)
    ->name('templates.item-adjustment');
