<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\ImisSsoController;
use App\Http\Controllers\Auth\ImisSsoLogoutController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\Auth\SessionHeartbeatController;
use App\Http\Controllers\AutomatedBackupController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\CodeTransferController;
use App\Http\Controllers\CollectingOfficerController;
use App\Http\Controllers\CollectionAnalysisController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataSyncController;
use App\Http\Controllers\DepositController;
use App\Http\Controllers\DocumentationController;
use App\Http\Controllers\LegacyExportController;
use App\Http\Controllers\LegacyImportController;
use App\Http\Controllers\Maintenance\AccountCodeController;
use App\Http\Controllers\Maintenance\ClassificationController;
use App\Http\Controllers\Maintenance\FundController;
use App\Http\Controllers\Maintenance\OrRangeController;
use App\Http\Controllers\Maintenance\PresetFeeController;
use App\Http\Controllers\Maintenance\SignatoryController;
use App\Http\Controllers\OfficeController;
use App\Http\Controllers\OfficeViewController;
use App\Http\Controllers\OrController;
use App\Http\Controllers\OrDeletionController;
use App\Http\Controllers\OrPrintController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReportIndexController;
use App\Http\Controllers\RestoreController;
use App\Http\Controllers\RestoredReceiptController;
use App\Http\Controllers\SettingsController;
use App\Http\Middleware\SaveToOneOffice;
use App\Http\Middleware\ShowOneOffice;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
});

// Not under `guest`: a token from IMIS is a new sign-in that replaces any
// session the browser still holds (see ImisSsoController).
Route::get('/sso', [ImisSsoController::class, 'show'])->middleware('throttle:30,1')->name('sso');
Route::post('/sso', [ImisSsoController::class, 'store'])->middleware('throttle:30,1')->name('sso.store');

// IMIS signs the person out of URRS when they sign out of IMIS.
Route::post('/sso/logout', ImisSsoLogoutController::class)->middleware('throttle:60,1')->name('sso.logout');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::post('/office-view', OfficeViewController::class)->name('office-view');
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');

    // Idle-timeout keep-alive; account-level like logout, so no permission gate.
    Route::post('/session/heartbeat', SessionHeartbeatController::class)->middleware('throttle:30,1')->name('session.heartbeat');

    Route::get('/reports/daily', [ReportController::class, 'daily'])->middleware(['can:reports.daily', 'cache.headers:no_store;private'])->name('reports.daily');
    Route::get('/reports/dcar', [ReportController::class, 'dcar'])->middleware(['can:reports.dcar', 'cache.headers:no_store;private', ShowOneOffice::class.':reports.dcar,Accountability (DCAR)'])->name('reports.dcar');
    Route::post('/reports/dcar', [ReportController::class, 'dcarSave'])->middleware(['can:reports.dcar', 'can:reports.save', SaveToOneOffice::class])->name('reports.dcar.save');
    Route::get('/reports/dcar/pdf', [ReportController::class, 'dcarPdf'])->middleware(['can:reports.dcar', 'cache.headers:no_store;private', ShowOneOffice::class.':reports.dcar,Accountability (DCAR)'])->name('reports.dcar.pdf');
    Route::get('/reports/collection', [ReportController::class, 'detailed'])->middleware(['can:reports.detailed', 'cache.headers:no_store;private'])->name('reports.collection');
    Route::get('/reports/collection/pdf', [ReportController::class, 'detailedPdf'])->middleware(['can:reports.detailed', 'cache.headers:no_store;private'])->name('reports.collection.pdf');
    Route::get('/reports/summary', [ReportController::class, 'summary'])->middleware(['can:reports.summary', 'cache.headers:no_store;private'])->name('reports.summary');
    Route::get('/reports/summary/pdf', [ReportController::class, 'summaryPdf'])->middleware(['can:reports.summary', 'cache.headers:no_store;private'])->name('reports.summary.pdf');
    Route::middleware(['can:reports.analysis', 'cache.headers:no_store;private'])->group(function () {
        Route::get('/reports/collection-analysis', [CollectionAnalysisController::class, 'index'])->name('reports.analysis');
        Route::get('/reports/collection-analysis/csv', [CollectionAnalysisController::class, 'csv'])->name('reports.analysis.csv');
    });
    Route::get('/reports', ReportIndexController::class)->name('reports.index');
    Route::get('/reports/cashbook', [ReportController::class, 'cashbook'])->middleware(['can:reports.analysis', 'cache.headers:no_store;private'])->name('reports.cashbook');
    Route::get('/reports/cashbook/pdf', [ReportController::class, 'cashbookPdf'])->middleware(['can:reports.analysis', 'cache.headers:no_store;private'])->name('reports.cashbook.pdf');
    Route::get('/reports/fund-remittance', [ReportController::class, 'fundRemittance'])->middleware(['can:reports.fund-remittance', 'cache.headers:no_store;private'])->name('reports.fund-remittance');
    Route::get('/reports/fund-remittance/pdf', [ReportController::class, 'fundRemittancePdf'])->middleware(['can:reports.fund-remittance', 'cache.headers:no_store;private'])->name('reports.fund-remittance.pdf');
    Route::get('/reports/raaf', [ReportController::class, 'raaf'])->middleware(['can:reports.raaf', 'cache.headers:no_store;private', ShowOneOffice::class.':reports.raaf,Accountable Forms (RAAF)'])->name('reports.raaf');
    Route::post('/reports/raaf', [ReportController::class, 'raafSave'])->middleware(['can:reports.raaf', 'can:reports.save', SaveToOneOffice::class])->name('reports.raaf.save');
    Route::get('/reports/raaf/pdf', [ReportController::class, 'raafPdf'])->middleware(['can:reports.raaf', 'cache.headers:no_store;private', ShowOneOffice::class.':reports.raaf,Accountable Forms (RAAF)'])->name('reports.raaf.pdf');

    Route::get('/or', [OrController::class, 'index'])->middleware('can:or.issue')->name('or.index');
    Route::get('/or/{or}', [OrController::class, 'show'])->whereNumber('or')->middleware(['can:or.issue', 'cache.headers:no_store;private'])->name('or.show');
    Route::get('/or/create', [OrController::class, 'create'])->middleware(['can:or.issue', 'cache.headers:no_store;private'])->name('or.create');
    Route::post('/or', [OrController::class, 'store'])->middleware('can:or.issue')->name('or.store');
    Route::post('/or/low-alert', [OrController::class, 'acknowledgeLow'])->middleware('can:or.issue')->name('or.low-alert');
    Route::middleware(['can:admin.backup', 'cache.headers:no_store;private'])->prefix('backup')->name('backup.')->group(function () {
        Route::get('/', [BackupController::class, 'index'])->name('index');
        Route::get('/download', [BackupController::class, 'download'])->name('download');
        Route::get('/seed', [BackupController::class, 'seed'])->name('seed');
        Route::post('/restore', [RestoreController::class, 'ask'])->name('restore');
        Route::post('/restore/approve', [RestoreController::class, 'approve'])->name('restore.approve');
        Route::delete('/restore', [RestoreController::class, 'withdraw'])->name('restore.withdraw');
        Route::get('/automated', [AutomatedBackupController::class, 'index'])->name('automated');
        Route::put('/automated', [AutomatedBackupController::class, 'save'])->name('automated.save');
        Route::post('/automated/run', [AutomatedBackupController::class, 'run'])->name('automated.run');
        Route::post('/automated/{job}/retry', [AutomatedBackupController::class, 'retry'])->whereNumber('job')->name('automated.retry');
        Route::post('/automated/alerts/{alert}', [AutomatedBackupController::class, 'acknowledge'])->whereNumber('alert')->name('automated.ack');
        Route::get('/automated/{job}/download', [AutomatedBackupController::class, 'download'])->whereNumber('job')->name('automated.download');
    });

    Route::middleware(['can:legacy.export', 'cache.headers:no_store;private'])->prefix('maintenance/legacy-export')->name('legacy-export.')->group(function () {
        Route::get('/', [LegacyExportController::class, 'index'])->name('index');
        Route::post('/generate', [LegacyExportController::class, 'generate'])->name('generate');
        Route::get('/result/{code}', [LegacyExportController::class, 'result'])->name('result');
        Route::get('/download/{code}', [LegacyExportController::class, 'download'])->name('download');
    });

    Route::prefix('maintenance/legacy-import')->name('legacy-import.')->middleware('cache.headers:no_store;private')->group(function () {
        Route::get('/', [LegacyImportController::class, 'index'])->name('index');
        Route::middleware('can:legacy.import')->group(function () {
            Route::post('/upload', [LegacyImportController::class, 'upload'])->name('upload');
            Route::post('/{id}/folder', [LegacyImportController::class, 'folder'])->whereNumber('id');
            Route::post('/{id}/mapping', [LegacyImportController::class, 'mapping'])->whereNumber('id');
            Route::post('/{id}/validate', [LegacyImportController::class, 'validateBatch'])->whereNumber('id');
            Route::post('/{id}/decide', [LegacyImportController::class, 'decide'])->whereNumber('id');
            Route::post('/{id}/import', [LegacyImportController::class, 'import'])->whereNumber('id');
            Route::post('/{id}/cancel', [LegacyImportController::class, 'cancel'])->whereNumber('id');
            Route::get('/{id}/report', [LegacyImportController::class, 'report'])->whereNumber('id');
        });
        Route::middleware('can:legacy.undo-all')->prefix('undo-all')->group(function () {
            Route::get('/', [LegacyImportController::class, 'undoAllPreview']);
            Route::post('/', [LegacyImportController::class, 'undoAllStart']);
            Route::get('/{job}', [LegacyImportController::class, 'undoAllJob'])->whereNumber('job');
            Route::post('/{job}/step', [LegacyImportController::class, 'undoAllStep'])->whereNumber('job');
            Route::post('/{job}/stop', [LegacyImportController::class, 'undoAllStop'])->whereNumber('job');
        });
        Route::middleware('can:legacy.undo')->group(function () {
            Route::get('/{id}/undo', [LegacyImportController::class, 'undoPreview'])->whereNumber('id');
            Route::post('/{id}/undo', [LegacyImportController::class, 'undo'])->whereNumber('id');
        });
        Route::get('/{id}', [LegacyImportController::class, 'show'])->whereNumber('id');
    });

    Route::middleware(['can:admin.sync', 'cache.headers:no_store;private'])->prefix('sync')->group(function () {
        Route::get('/', [DataSyncController::class, 'index'])->name('sync.index');
        Route::get('/export', [DataSyncController::class, 'export'])->name('sync.export');
        Route::post('/import', [DataSyncController::class, 'import'])->middleware(SaveToOneOffice::class)->name('sync.import');
    });
    Route::middleware(['can:admin.backup', 'cache.headers:no_store;private'])->prefix('maintenance/data')->group(function () {
        Route::get('/', [CodeTransferController::class, 'index'])->name('transfer.index');
        Route::get('/export-codes', [CodeTransferController::class, 'export'])->name('transfer.export');
        Route::post('/import-codes', [CodeTransferController::class, 'import'])->name('transfer.import');
    });

    Route::get('/docs/manual', [DocumentationController::class, 'manual'])->middleware('can:docs.manual')->name('docs.manual');
    Route::get('/docs/whats-new', [DocumentationController::class, 'whatsNew'])->middleware('can:docs.whats-new')->name('docs.whats-new');

    Route::get('/audit', [AuditLogController::class, 'index'])->middleware(['can:admin.audit', 'cache.headers:no_store;private'])->name('audit.index');
    Route::get('/or/codes', [OrController::class, 'codes'])->middleware('can:or.issue')->name('or.codes');
    Route::get('/or/{or}/edit', [OrController::class, 'edit'])->whereNumber('or')->middleware(['can:or.edit', 'cache.headers:no_store;private'])->name('or.edit');
    Route::put('/or/{or}', [OrController::class, 'update'])->whereNumber('or')->middleware('can:or.edit')->name('or.update');
    Route::middleware(['can:or.issue', 'cache.headers:no_store;private'])->where(['or' => '[0-9]+'])->group(function () {
        Route::get('/or/{or}/print-check', [OrPrintController::class, 'check'])->name('or.print.check');
        Route::post('/or/{or}/print-request', [OrPrintController::class, 'request'])->name('or.print.request');
        Route::get('/or/{or}/pdf', [OrPrintController::class, 'pdf'])->name('or.print.pdf');
        Route::get('/or/{or}/escp', [OrPrintController::class, 'escp'])->name('or.print.escp');
    });
    Route::post('/or/{or}/cancel', [OrController::class, 'cancel'])->whereNumber('or')->middleware('can:or.cancel')->name('or.cancel');
    Route::middleware(['can:or.issue', 'cache.headers:no_store;private'])->prefix('or/restored')->name('or.restored.')->group(function () {
        Route::get('/', [RestoredReceiptController::class, 'index'])->name('index');
        Route::post('/{id}/done', [RestoredReceiptController::class, 'done'])->whereNumber('id')->name('done');
    });
    Route::middleware(['can:or.delete', 'cache.headers:no_store;private'])->prefix('or/deleted')->name('or.deleted.')->group(function () {
        Route::get('/', [OrDeletionController::class, 'index'])->name('index');
        Route::post('/{id}/approve', [OrDeletionController::class, 'approve'])->whereNumber('id')->name('approve');
        Route::post('/{id}/reject', [OrDeletionController::class, 'reject'])->whereNumber('id')->name('reject');
    });
    Route::delete('/or/{or}', [OrController::class, 'destroy'])->whereNumber('or')->middleware('can:or.delete')->name('or.destroy');

    Route::middleware('can:deposits')->prefix('deposits')->name('deposits.')->group(function () {
        Route::get('/', [DepositController::class, 'index'])->middleware('cache.headers:no_store;private')->name('index');
        Route::post('/', [DepositController::class, 'store'])->middleware(SaveToOneOffice::class)->name('store');
        Route::post('/remarks', [DepositController::class, 'remark'])->middleware(SaveToOneOffice::class)->name('remark');
        Route::get('/pdf', [DepositController::class, 'pdf'])->middleware('cache.headers:no_store;private')->name('pdf');
        Route::get('/csv', [DepositController::class, 'csv'])->middleware('cache.headers:no_store;private')->name('csv');
        Route::put('/{deposit}', [DepositController::class, 'update'])->whereNumber('deposit')->name('update');
        Route::delete('/{deposit}', [DepositController::class, 'destroy'])->whereNumber('deposit')->name('destroy');
    });

    // Maintenance. Keys are the legacy "maint" slots; every route is open only to its permission.
    Route::prefix('maintenance')->name('maintenance.')->group(function () {
        Route::middleware('can:maintenance.funds')->group(function () {
            Route::get('/funds', [FundController::class, 'index'])->name('funds');
            Route::post('/funds', [FundController::class, 'store'])->name('funds.store');
            Route::put('/funds/{fund}', [FundController::class, 'update'])->where('fund', '[A-Za-z0-9]+')->name('funds.update');
            Route::delete('/funds/{fund}', [FundController::class, 'destroy'])->where('fund', '[A-Za-z0-9]+')->name('funds.destroy');
        });
        Route::middleware('can:maintenance.codes')->group(function () {
            Route::get('/codes', [AccountCodeController::class, 'index'])->name('codes');
            Route::post('/codes', [AccountCodeController::class, 'store'])->name('codes.store');
            Route::put('/codes', [AccountCodeController::class, 'update'])->name('codes.update');
            Route::delete('/codes', [AccountCodeController::class, 'destroy'])->name('codes.destroy');
        });
        Route::middleware('can:maintenance.fees')->group(function () {
            Route::get('/fees', [PresetFeeController::class, 'index'])->name('fees');
            Route::post('/fees', [PresetFeeController::class, 'store'])->name('fees.store');
            Route::put('/fees', [PresetFeeController::class, 'update'])->name('fees.update');
            Route::delete('/fees', [PresetFeeController::class, 'destroy'])->name('fees.destroy');
        });
        Route::middleware('can:maintenance.signatories')->group(function () {
            Route::get('/signatories', [SignatoryController::class, 'index'])->name('signatories');
            Route::post('/signatories', [SignatoryController::class, 'store'])->name('signatories.store');
            Route::post('/signatories/sync', [SignatoryController::class, 'sync'])->name('signatories.sync');
            Route::post('/signatories/defaults', [SignatoryController::class, 'defaults'])->name('signatories.defaults');
            Route::put('/signatories/{signatory}', [SignatoryController::class, 'update'])->whereNumber('signatory')->name('signatories.update');
            Route::delete('/signatories/{signatory}', [SignatoryController::class, 'destroy'])->whereNumber('signatory')->name('signatories.destroy');
        });
        Route::middleware('can:maintenance.or-ranges')->group(function () {
            Route::get('/or-ranges', [OrRangeController::class, 'index'])->name('or-ranges');
            Route::post('/or-ranges', [OrRangeController::class, 'store'])->name('or-ranges.store');
            Route::post('/or-ranges/{range}/activate', [OrRangeController::class, 'activate'])->whereNumber('range')->name('or-ranges.activate');
            Route::post('/or-ranges/{range}/recompute', [OrRangeController::class, 'recompute'])->whereNumber('range')->name('or-ranges.recompute');
            Route::delete('/or-ranges/{range}', [OrRangeController::class, 'destroy'])->whereNumber('range')->name('or-ranges.destroy');
        });
        Route::middleware('can:maintenance.classifications')->prefix('classifications')->name('classifications.')->group(function () {
            Route::get('/', [ClassificationController::class, 'index'])->name('index');
            Route::post('/category', [ClassificationController::class, 'storeCategory'])->name('category.store');
            Route::put('/category', [ClassificationController::class, 'updateCategory'])->name('category.update');
            Route::post('/category/status', [ClassificationController::class, 'categoryStatus'])->name('category.status');
            Route::post('/subcategory', [ClassificationController::class, 'storeSubcategory'])->name('subcategory.store');
            Route::put('/subcategory', [ClassificationController::class, 'updateSubcategory'])->name('subcategory.update');
            Route::post('/subcategory/status', [ClassificationController::class, 'subcategoryStatus'])->name('subcategory.status');
            Route::post('/subtotal', [ClassificationController::class, 'renameSubtotal'])->name('subtotal.rename');
        });
    });

    Route::middleware('can:admin.officers')->prefix('officers')->name('officers.')->group(function () {
        Route::get('/', [CollectingOfficerController::class, 'index'])->name('index');
        Route::get('/staff', [CollectingOfficerController::class, 'staff'])->name('staff');
        Route::post('/sync', [CollectingOfficerController::class, 'sync'])->name('sync');
        Route::put('/{imisUser}/role', [CollectingOfficerController::class, 'role'])->whereNumber('imisUser')->name('role');
        Route::post('/{imisUser}/reassign', [CollectingOfficerController::class, 'reassign'])->whereNumber('imisUser')->name('reassign');
    });

    Route::middleware('can:admin.offices')->prefix('office')->name('office.')->group(function () {
        Route::get('/', [OfficeController::class, 'index'])->name('index');
        Route::get('/create', [OfficeController::class, 'create'])->name('create');
        Route::post('/', [OfficeController::class, 'store'])->name('store');
        Route::get('/{office}', [OfficeController::class, 'show'])->whereNumber('office')->name('show');
        Route::get('/{office}/edit', [OfficeController::class, 'edit'])->whereNumber('office')->name('edit');
        Route::put('/{office}', [OfficeController::class, 'update'])->whereNumber('office')->name('update');
        Route::delete('/{office}', [OfficeController::class, 'destroy'])->whereNumber('office')->name('destroy');
    });

    Route::get('/settings', [SettingsController::class, 'index'])->middleware('can:admin.settings')->name('settings');
    Route::put('/settings', [SettingsController::class, 'update'])->middleware('can:admin.settings')->name('settings.update');
});
