<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\CatalogController;
use App\Http\Controllers\Admin\SlaController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\Admin\TeamController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\WebsiteController;
use App\Http\Controllers\WorkLogController;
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
    Route::post('/account/mfa', [AccountController::class, 'startMfa'])->name('account.mfa.start');
    Route::post('/account/mfa/confirm', [AccountController::class, 'confirmMfa'])->name('account.mfa.confirm');
    Route::post('/account/mfa/disable', [AccountController::class, 'disableMfa'])->name('account.mfa.disable');

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/my-work', [DashboardController::class, 'myWork'])->name('my-work');
    Route::get('/calendar', [DashboardController::class, 'calendar'])->name('calendar');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications');
    Route::get('/notifications/poll', [NotificationController::class, 'poll'])->name('notifications.poll');
    Route::post('/notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notifications/{notification}', [NotificationController::class, 'open'])->name('notifications.open')->whereNumber('notification');

    Route::middleware('can.do:inbox.manage')->group(function () {
        Route::get('/inbox', [InboxController::class, 'index'])->name('inbox.index');
        Route::get('/inbox/create', [InboxController::class, 'create'])->name('inbox.create');
        Route::post('/inbox/messages', [InboxController::class, 'store'])->name('inbox.store');
        Route::get('/inbox/messages/{message}', [InboxController::class, 'show'])->name('inbox.show');
        Route::patch('/inbox/messages/{message}', [InboxController::class, 'update'])->name('inbox.update');
        Route::post('/inbox/messages/{message}/link', [InboxController::class, 'link'])->name('inbox.link');
        Route::post('/inbox/messages/{message}/bounce', [InboxController::class, 'bounce'])->name('inbox.bounce');
    });

    Route::get('/tickets', [TicketController::class, 'index'])->name('tickets.index')->middleware('can.do:tickets.view');
    Route::post('/tickets/filters', [TicketController::class, 'saveFilter'])->name('tickets.filters.store');
    Route::delete('/tickets/filters/{filter}', [TicketController::class, 'deleteFilter'])->name('tickets.filters.destroy');
    Route::get('/tickets/create', [TicketController::class, 'create'])->name('tickets.create')->middleware('can.do:tickets.create');
    Route::post('/tickets', [TicketController::class, 'store'])->name('tickets.store')->middleware('can.do:tickets.create');
    Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
    Route::patch('/tickets/{ticket}', [TicketController::class, 'update'])->name('tickets.update');
    Route::post('/tickets/{ticket}/assignments', [TicketController::class, 'assign'])->name('tickets.assignments');

    Route::get('/tickets/{ticket}/messages/create', [MessageController::class, 'create'])->name('messages.create');
    Route::post('/tickets/{ticket}/messages/preview', [MessageController::class, 'preview'])->name('messages.preview');
    Route::get('/tickets/{ticket}/messages/{message}', [MessageController::class, 'show'])->name('messages.show')->whereNumber('message');
    Route::post('/tickets/{ticket}/messages/send', [MessageController::class, 'send'])->name('messages.send');
    Route::post('/tickets/{ticket}/messages/{message}/manage', [MessageController::class, 'manage'])->name('messages.manage')->whereNumber('message');

    // Mọi lệnh nghiệp vụ còn lại: accept, return, start, wait, resume, submit-test, close, reopen...
    Route::post('/tickets/{ticket}/{action}', [TicketController::class, 'run'])->name('tickets.run')->where('action', '[a-z-]+');

    Route::post('/work-logs/{workLog}/stop', [WorkLogController::class, 'stop'])->name('work-logs.stop');
    Route::post('/work-logs/{workLog}/billable', [WorkLogController::class, 'billable'])->name('work-logs.billable');
    Route::get('/attachments/{attachment}/download', [AttachmentController::class, 'download'])->name('attachments.download');
    Route::post('/attachments/{attachment}/scope', [AttachmentController::class, 'scope'])->name('attachments.scope');

    Route::middleware('can.do:directory.view')->group(function () {
        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show')->whereNumber('customer');
        Route::get('/websites/{website}', [WebsiteController::class, 'show'])->name('websites.show')->whereNumber('website');
    });
    Route::middleware('can.do:directory.manage')->group(function () {
        Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::patch('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
        Route::post('/customers/{customer}/contacts', [CustomerController::class, 'saveContact'])->name('contacts.save');
        Route::post('/customers/{customer}/websites', [WebsiteController::class, 'store'])->name('websites.store');
        Route::patch('/websites/{website}', [WebsiteController::class, 'update'])->name('websites.update');
        Route::post('/websites/{website}/services', [WebsiteController::class, 'saveService'])->name('services.save');
        Route::post('/websites/{website}/access', [WebsiteController::class, 'saveAccess'])->name('access.save');
        Route::post('/websites/{website}/snapshots', [WebsiteController::class, 'saveSnapshot'])->name('snapshots.save');
        Route::post('/websites/{website}/transfer', [WebsiteController::class, 'transfer'])->name('websites.transfer');
    });

    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index')->middleware('can.do:reports.view');
    Route::get('/reports/tickets', [ReportController::class, 'tickets'])->name('reports.tickets')->middleware('can.do:reports.view');
    Route::get('/reports/client', [ReportController::class, 'client'])->name('reports.client')->middleware('can.do:reports.client');
    Route::post('/reports/exports', [ReportController::class, 'export'])->name('reports.export')->middleware('can.do:reports.export,reports.client');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::middleware('can.do:admin.users')->group(function () {
            Route::get('/users', [UserController::class, 'index'])->name('users');
            Route::get('/users/create', [UserController::class, 'edit'])->name('users.create');
            Route::get('/users/{user}', [UserController::class, 'edit'])->name('users.edit');
            Route::post('/users/{user?}', [UserController::class, 'save'])->name('users.save');
            Route::post('/users/{user}/invite', [UserController::class, 'invite'])->name('users.invite');
            Route::post('/users/{user}/reset-mfa', [UserController::class, 'resetMfa'])->name('users.reset-mfa');
            Route::get('/teams', [TeamController::class, 'index'])->name('teams');
            Route::post('/teams/{team?}', [TeamController::class, 'save'])->name('teams.save');
            Route::get('/roles', [TeamController::class, 'roles'])->name('roles');
            Route::post('/roles', [TeamController::class, 'saveRoles'])->name('roles.save');
        });
        Route::middleware('can.do:admin.settings')->group(function () {
            Route::get('/sla', [SlaController::class, 'index'])->name('sla');
            Route::post('/sla/policies', [SlaController::class, 'savePolicy'])->name('sla.policies');
            Route::post('/sla/policies/{policy}/state', [SlaController::class, 'policyState'])->name('sla.policy-state');
            Route::post('/sla/calendars/{calendar?}', [SlaController::class, 'saveCalendar'])->name('sla.calendars');
            Route::post('/sla/calendars/{calendar}/exceptions', [SlaController::class, 'saveException'])->name('sla.exceptions');
            Route::get('/catalog', [CatalogController::class, 'index'])->name('catalog');
            Route::post('/catalog/categories/{category?}', [CatalogController::class, 'saveCategory'])->name('catalog.category');
            Route::post('/catalog/templates', [CatalogController::class, 'saveTemplate'])->name('catalog.template');
            Route::post('/catalog/mailboxes', [CatalogController::class, 'saveMailbox'])->name('catalog.mailbox');
            Route::get('/system', [SystemController::class, 'health'])->name('system');
            Route::post('/system/test-mail', [SystemController::class, 'testMail'])->name('system.test-mail')->middleware('throttle:5,10');
        });
        Route::get('/audit', [SystemController::class, 'audit'])->name('audit')->middleware('can.do:admin.audit');
    });
});
