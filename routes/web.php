<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DevController;
use App\Http\Controllers\DevReportController;
use App\Http\Controllers\RenewalController;
use App\Http\Controllers\ReplyController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\TicketController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/login/mfa', [AuthController::class, 'showMfa'])->name('login.mfa');
    Route::post('/login/mfa', [AuthController::class, 'mfa']);
    Route::get('/forgot-password', [AuthController::class, 'showForgot'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'forgot'])->middleware('throttle:5,10');
    Route::get('/reset-password/{token}', [AuthController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'reset'])->middleware('throttle:10,10')->name('password.update');
});

Route::middleware(['auth', 'ready'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/account', [AccountController::class, 'show'])->name('account.show');
    Route::post('/account/password', [AccountController::class, 'password'])->name('account.password');
    Route::post('/account/sessions', [AccountController::class, 'logoutOthers'])->name('account.sessions');

    Route::middleware('support')->group(function () {
        Route::post('/account/mfa', [AccountController::class, 'startMfa'])->name('account.mfa.start');
        Route::post('/account/mfa/confirm', [AccountController::class, 'confirmMfa'])->name('account.mfa.confirm');
        Route::post('/account/mfa/disable', [AccountController::class, 'disableMfa'])->name('account.mfa.disable');

        Route::get('/', [TicketController::class, 'index'])->name('tickets.index');
        Route::get('/tickets/create', [TicketController::class, 'create'])->name('tickets.create');
        Route::post('/tickets', [TicketController::class, 'store'])->name('tickets.store');
        Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show')->whereNumber('ticket');
        Route::patch('/tickets/{ticket}', [TicketController::class, 'update'])->name('tickets.update');
        Route::post('/tickets/{ticket}/status', [TicketController::class, 'status'])->name('tickets.status');
        Route::get('/files/{attachment}', [TicketController::class, 'file'])->name('files.show')->whereNumber('attachment');
        Route::delete('/files/{attachment}', [TicketController::class, 'deleteFile'])->name('files.destroy');

        Route::get('/replies', [ReplyController::class, 'index'])->name('replies');
        Route::post('/replies', [ReplyController::class, 'save'])->name('replies.save');

        Route::get('/report', [DevReportController::class, 'index'])->name('report');
        Route::post('/report/text', [DevReportController::class, 'text'])->name('report.text');
        Route::post('/report/sent', [DevReportController::class, 'sent'])->name('report.sent');

        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/lookup', [CustomerController::class, 'lookup'])->name('customers.lookup');
        Route::get('/customers/create', [CustomerController::class, 'edit'])->name('customers.create');
        Route::post('/customers/{customer?}', [CustomerController::class, 'save'])->name('customers.save')->whereNumber('customer');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show')->whereNumber('customer');
        Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
        Route::get('/customers/{customer}/accounts', [CustomerController::class, 'accounts'])->name('customers.accounts');
        Route::post('/customers/{customer}/accounts', [CustomerController::class, 'saveAccounts'])->name('customers.accounts.save');
        Route::post('/customers/{customer}/share', [CustomerController::class, 'renewShare'])->name('customers.share');

        Route::get('/renewals', [RenewalController::class, 'index'])->name('renewals.index');
        Route::get('/renewals/create', [RenewalController::class, 'edit'])->name('renewals.create');
        Route::get('/renewals/{renewal}', [RenewalController::class, 'edit'])->name('renewals.edit')->whereNumber('renewal');
        Route::post('/renewals/{renewal?}', [RenewalController::class, 'save'])->name('renewals.save')->whereNumber('renewal');
        Route::post('/renewals/{renewal}/extend', [RenewalController::class, 'extend'])->name('renewals.extend');

        Route::middleware('admin')->prefix('settings')->group(function () {
            Route::get('/', [SettingController::class, 'index'])->name('settings');
            Route::post('/', [SettingController::class, 'save'])->name('settings.save');
            Route::post('/allowed-ips', [SettingController::class, 'saveIps'])->name('settings.ips');
            Route::post('/groups/{group?}', [SettingController::class, 'saveGroup'])->name('settings.group');
            Route::post('/test-mail', [SettingController::class, 'testMail'])->name('settings.test-mail')->middleware('throttle:5,10');
            Route::post('/clean-images', [SettingController::class, 'cleanImages'])->name('settings.clean-images');
            Route::get('/users/create', [SettingController::class, 'editUser'])->name('users.create');
            Route::get('/users/{user}', [SettingController::class, 'editUser'])->name('users.edit')->whereNumber('user');
            Route::post('/users/{user?}', [SettingController::class, 'saveUser'])->name('users.save')->whereNumber('user');
            Route::post('/users/{user}/reset-mfa', [SettingController::class, 'resetMfa'])->name('users.reset-mfa');
        });
    });

    // Dev: trang việc của mình và phiếu của khách được giao. Support cũng mở được phiếu để xem thử.
    Route::get('/viec', [DevController::class, 'home'])->name('dev.home');
    // Link phiếu nằm ngay sau tên miền nên phải khai báo sau mọi đường dẫn khác.
    Route::middleware('throttle:120,1')->prefix('{token}')->where(['token' => '[2-9a-z]{8}'])->name('dev.')->group(function () {
        Route::get('/', [DevController::class, 'show'])->name('show');
        Route::post('/tai-khoan', [DevController::class, 'accounts'])->name('accounts');
        Route::post('/y/{number}/done', [DevController::class, 'markDone'])->name('done')->whereNumber('number');
        Route::post('/y/{number}/undo', [DevController::class, 'undo'])->name('undo')->whereNumber('number');
        Route::get('/tep/{attachment}', [DevController::class, 'file'])->name('file')->whereNumber('attachment');
    });
});
