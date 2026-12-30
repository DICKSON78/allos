<?php

use App\Http\Controllers\Office\AccessController;
use App\Http\Controllers\Office\AccountController;
use App\Http\Controllers\Office\ApplicantController;
use App\Http\Controllers\Office\ApprovalController;
use App\Http\Controllers\Office\AssessmentController;
use App\Http\Controllers\Office\AssetCareController;
use App\Http\Controllers\Office\AssetController;
use App\Http\Controllers\Office\AttachmentController;
use App\Http\Controllers\Office\AttendanceController;
use App\Http\Controllers\Office\AuditController;
use App\Http\Controllers\Office\AutomationController;
use App\Http\Controllers\Office\BillController;
use App\Http\Controllers\Office\BudgetController;
use App\Http\Controllers\Office\CalendarController;
use App\Http\Controllers\Office\CallController;
use App\Http\Controllers\Office\CampaignController;
use App\Http\Controllers\Office\CandidateController;
use App\Http\Controllers\Office\ChatController;
use App\Http\Controllers\Office\ChatDeskController;
use App\Http\Controllers\Office\ClientController;
use App\Http\Controllers\Office\ContractController;
use App\Http\Controllers\Office\CreditNoteController;
use App\Http\Controllers\Office\CrmController;
use App\Http\Controllers\Office\CrmEmailController;
use App\Http\Controllers\Office\CrmSetupController;
use App\Http\Controllers\Office\DashboardController;
use App\Http\Controllers\Office\DealController;
use App\Http\Controllers\Office\DocumentController;
use App\Http\Controllers\Office\EmployeeController;
use App\Http\Controllers\Office\ExpenseController;
use App\Http\Controllers\Office\FinanceController;
use App\Http\Controllers\Office\InterviewController;
use App\Http\Controllers\Office\InvoiceController;
use App\Http\Controllers\Office\LeadController;
use App\Http\Controllers\Office\LeaveController;
use App\Http\Controllers\Office\LiveController;
use App\Http\Controllers\Office\LoanController;
use App\Http\Controllers\Office\LoginController;
use App\Http\Controllers\Office\MeetingController;
use App\Http\Controllers\Office\OfferController;
use App\Http\Controllers\Office\OfficeController;
use App\Http\Controllers\Office\OvertimeController;
use App\Http\Controllers\Office\PayEmployeeController;
use App\Http\Controllers\Office\PayrollController;
use App\Http\Controllers\Office\PayStructureController;
use App\Http\Controllers\Office\PeopleController;
use App\Http\Controllers\Office\PortfolioController;
use App\Http\Controllers\Office\PostController;
use App\Http\Controllers\Office\ProjectController;
use App\Http\Controllers\Office\ProjectPlanController;
use App\Http\Controllers\Office\PurchaseController;
use App\Http\Controllers\Office\PurchaseOrderController;
use App\Http\Controllers\Office\PurchaseReportController;
use App\Http\Controllers\Office\PushController;
use App\Http\Controllers\Office\QuotationController;
use App\Http\Controllers\Office\ReceptionController;
use App\Http\Controllers\Office\RecruitmentReportController;
use App\Http\Controllers\Office\RecurringInvoiceController;
use App\Http\Controllers\Office\ReportController;
use App\Http\Controllers\Office\SalesActivityController;
use App\Http\Controllers\Office\SalesReportController;
use App\Http\Controllers\Office\ScheduleController;
use App\Http\Controllers\Office\SettingController;
use App\Http\Controllers\Office\SignatureController;
use App\Http\Controllers\Office\StockController;
use App\Http\Controllers\Office\SupplierController;
use App\Http\Controllers\Office\SupplierQuoteController;
use App\Http\Controllers\Office\SupportDeskController;
use App\Http\Controllers\Office\SystemController;
use App\Http\Controllers\Office\TaskController;
use App\Http\Controllers\Office\TicketController;
use App\Http\Controllers\Office\TimeController;
use App\Http\Controllers\Office\TimesheetController;
use App\Http\Controllers\Office\VacancyController;
use App\Http\Controllers\Office\VisitorController;
use Illuminate\Support\Facades\Route;

// Loaded with the "web", "auth" and "active" middleware under /office (see bootstrap/app.php).

Route::get('/', DashboardController::class)->name('dashboard');
Route::get('attachments/{attachment}', [AttachmentController::class, 'show']);

// Projects and tasks. Membership is checked by ProjectPolicy.
Route::controller(ProjectController::class)->group(function () {
    Route::get('projects', 'index');
    Route::post('projects', 'store')->middleware('can:projects.create');
    Route::get('projects/{project}', 'show')->whereNumber('project');
    Route::put('projects/{project}', 'update');
    Route::delete('projects/{project}', 'destroy');
    Route::get('projects/{project}/export', 'export');
    Route::put('projects/{project}/members/{user}', 'setRole')->withoutScopedBindings();
});
Route::controller(ProjectPlanController::class)->prefix('projects/{project}')->group(function () {
    Route::post('milestones', 'storeMilestone');
    Route::put('milestones/{milestone}', 'updateMilestone');
    Route::post('milestones/{milestone}/toggle', 'toggleMilestone');
    Route::delete('milestones/{milestone}', 'destroyMilestone');
    Route::post('sprints', 'storeSprint');
    Route::put('sprints/{sprint}', 'updateSprint');
    Route::post('sprints/{sprint}/start', 'startSprint');
    Route::post('sprints/{sprint}/close', 'closeSprint');
    Route::delete('sprints/{sprint}', 'destroySprint');
    Route::post('labels', 'storeLabel');
    Route::put('labels/{label}', 'updateLabel');
    Route::delete('labels/{label}', 'destroyLabel');
    Route::post('risks', 'storeRisk');
    Route::put('risks/{risk}', 'updateRisk');
    Route::delete('risks/{risk}', 'destroyRisk');
    Route::post('updates', 'storeUpdate');
    Route::delete('updates/{update}', 'destroyUpdate');
    Route::post('files', 'attach');
    Route::delete('files/{file}', 'detach')->whereNumber('file');
});
Route::controller(TaskController::class)->group(function () {
    Route::get('my-tasks', 'mine');
    Route::post('projects/{project}/tasks', 'store');
    Route::post('projects/{project}/tasks/bulk', 'bulk');
    Route::get('tasks/{task}', 'show');
    Route::put('tasks/{task}', 'update');
    Route::post('tasks/{task}/move', 'move');
    Route::put('tasks/{task}/status', 'status');
    Route::delete('tasks/{task}', 'destroy');
    Route::post('tasks/{task}/watch', 'watch');
    Route::post('tasks/{task}/comments', 'comment');
    Route::put('tasks/{task}/comments/{comment}', 'updateComment')->whereNumber('comment');
    Route::delete('tasks/{task}/comments/{comment}', 'destroyComment')->whereNumber('comment');
    Route::post('tasks/{task}/checklist', 'addChecklistItem');
    Route::post('tasks/{task}/checklist/{item}/toggle', 'toggleChecklistItem');
    Route::delete('tasks/{task}/checklist/{item}', 'removeChecklistItem');
    Route::post('tasks/{task}/files', 'attach');
    Route::delete('tasks/{task}/files/{file}', 'detach')->whereNumber('file');
});
Route::controller(TimeController::class)->group(function () {
    Route::get('project-time', 'index');
    Route::get('project-time/export', 'export');
    Route::get('workload', 'workload')->middleware('can:projects.view-all');
    Route::post('tasks/{task}/time', 'store');
    Route::put('tasks/{task}/time/{log}', 'update')->whereNumber('log');
    Route::delete('tasks/{task}/time/{log}', 'destroy')->whereNumber('log');
    Route::post('tasks/{task}/timer', 'start');
    Route::post('timer/stop', 'stop');
});
// Chat. Access is checked by ChannelPolicy.
Route::controller(ChatDeskController::class)->prefix('chat')->group(function () {
    Route::get('threads', 'threads');
    Route::get('mentions', 'mentions');
    Route::get('saved', 'saved');
    Route::get('drafts', 'drafts');
    Route::get('browse', 'browse');
    Route::post('messages/{message}/save', 'save');
    Route::delete('messages/{message}/save', 'unsave');
    Route::post('messages/{message}/done', 'finishSaved');
    Route::post('{channel}/draft', 'draft')->whereNumber('channel');
    Route::delete('drafts/{draft}', 'destroyDraft');
    Route::post('{channel}/schedule', 'schedule')->whereNumber('channel')->middleware('throttle:chat');
    Route::put('scheduled/{scheduled}', 'updateScheduled');
    Route::post('scheduled/{scheduled}/send', 'sendScheduled');
    Route::delete('scheduled/{scheduled}', 'destroyScheduled');
    Route::put('status', 'status');
    Route::put('quiet', 'quiet');
    Route::get('groups', 'groups');
    Route::middleware('can:office.manage')->group(function () {
        Route::post('groups', 'storeGroup');
        Route::put('groups/{group}', 'updateGroup');
        Route::delete('groups/{group}', 'destroyGroup');
    });
    Route::get('apps', 'apps');
    Route::post('apps', 'storeApp');
    Route::put('apps/{webhook}', 'updateApp');
    Route::post('apps/{webhook}/renew', 'renewApp');
    Route::delete('apps/{webhook}', 'destroyApp');
});
Route::controller(CallController::class)->prefix('chat')->group(function () {
    Route::post('{channel}/call', 'start')->whereNumber('channel')->middleware('throttle:chat');
    Route::post('calls/{call}/join', 'join');
    Route::post('calls/{call}/alive', 'alive');
    Route::post('calls/{call}/leave', 'leave');
});
Route::controller(ChatController::class)->prefix('chat')->group(function () {
    Route::get('/', 'index');
    Route::get('search', 'search');
    Route::post('channels', 'storeChannel');
    Route::post('direct', 'direct');
    Route::get('messages/{message}', 'message');
    Route::patch('messages/{message}', 'update')->middleware('throttle:chat');
    Route::delete('messages/{message}', 'destroy');
    Route::post('messages/{message}/react', 'react')->middleware('throttle:chat');
    Route::post('messages/{message}/pin', 'pin');
    Route::post('messages/{message}/task', 'toTask');
    Route::post('messages/{message}/read', 'readThread');
    Route::post('messages/{message}/unread', 'unread');
    Route::prefix('{channel}')->whereNumber('channel')->group(function () {
        Route::get('/', 'show');
        Route::put('/', 'updateChannel');
        Route::delete('/', 'destroyChannel');
        Route::get('open', 'open');
        Route::put('settings', 'settings');
        Route::get('messages', 'messages');
        Route::post('messages', 'store')->middleware('throttle:chat');
        Route::post('task', 'task')->middleware('throttle:chat');
        Route::post('read', 'read');
        Route::post('join', 'join');
        Route::post('leave', 'leave');
        Route::put('members', 'updateMembers');
        Route::post('archive', 'archive');
    });
});

Route::controller(PushController::class)->group(function () {
    Route::get('push', 'key');
    Route::post('push', 'store');
    Route::delete('push', 'destroy');
});

// People
Route::controller(PeopleController::class)->group(function () {
    Route::get('people', 'index');
    Route::middleware('can:people.manage')->group(function () {
        Route::post('people', 'store');
        Route::put('people/{user}', 'update')->whereNumber('user');
        Route::post('departments', 'storeDepartment');
        Route::put('departments/{department}', 'updateDepartment');
        Route::delete('departments/{department}', 'destroyDepartment');
    });
    Route::middleware('can:users.manage')->group(function () {
        Route::post('people/import', 'import');
        Route::get('people/import-template', 'importTemplate');
    });
});
// Who may open which module, and the accounts.
Route::controller(AccessController::class)->middleware('can:users.manage')->prefix('access')->group(function () {
    Route::get('/', 'index');
    Route::post('roles', 'storeRole');
    Route::put('roles/{role}', 'updateRole');
    Route::delete('roles/{role}', 'destroyRole');
    Route::put('people/{user}', 'updatePerson');
    Route::post('people/{user}/password', 'password');
});
Route::controller(AttendanceController::class)->group(function () {
    Route::get('attendance', 'index');
    Route::post('attendance/in', 'checkIn');
    Route::post('attendance/out', 'checkOut');
    Route::get('attendance/corrections', 'corrections');
    Route::post('attendance/corrections', 'requestCorrection');
    Route::post('attendance/corrections/{correction}/decide', 'decideCorrection');
    Route::post('attendance/corrections/{correction}/cancel', 'cancelCorrection');
    Route::middleware('can:leave.approve')->group(function () {
        Route::get('attendance/team', 'team');
        Route::get('attendance/report', 'report');
        Route::get('attendance/export', 'export');
    });
    Route::middleware('can:people.manage')->group(function () {
        Route::post('attendance', 'correct');
        Route::delete('attendance/{attendance}', 'destroy');
    });
});
Route::controller(TimesheetController::class)->prefix('timesheets')->group(function () {
    Route::get('/', 'index');
    Route::post('/', 'store');
    Route::get('{timesheet}', 'show');
    Route::get('{timesheet}/pdf', 'pdf');
    Route::post('{timesheet}/approve', 'approve')->middleware('can:leave.approve');
    Route::post('{timesheet}/return', 'giveBack')->middleware('can:leave.approve');
});
Route::controller(ScheduleController::class)->prefix('schedule')->middleware('can:people.manage')->group(function () {
    Route::get('/', 'index');
    Route::post('shifts', 'storeShift');
    Route::put('shifts/{shift}', 'updateShift');
    Route::delete('shifts/{shift}', 'destroyShift');
    Route::put('shifts/{shift}/people', 'people');
    Route::post('holidays', 'storeHoliday');
    Route::post('holidays/usual', 'usualHolidays');
    Route::put('holidays/{holiday}', 'updateHoliday');
    Route::delete('holidays/{holiday}', 'destroyHoliday');
    Route::put('signature', 'signature');
});
// The file of one employee: open to HR, the person and their manager. EmployeeController decides who sees what.
Route::controller(EmployeeController::class)->prefix('people/{user}')->whereNumber('user')->group(function () {
    Route::get('/', 'show');
    Route::put('contact', 'updateContact');
    Route::put('profile', 'updateProfile')->middleware('can:people.manage');
    Route::post('files', 'storeFile')->middleware('can:people.manage');
    Route::delete('files/{file}', 'destroyFile')->middleware('can:people.manage')->whereNumber('file');
    Route::post('files/{file}/sign', 'signFile')->whereNumber('file');
    Route::post('reviews', 'storeReview');
    Route::put('reviews/{review}', 'updateReview')->whereNumber('review');
    Route::post('reviews/{review}/share', 'shareReview')->whereNumber('review');
    Route::post('reviews/{review}/sign', 'signReview')->whereNumber('review');
    Route::delete('reviews/{review}', 'destroyReview')->whereNumber('review');
    Route::middleware('can:people.manage')->group(function () {
        Route::post('steps', 'storeStep');
        Route::post('steps/start', 'startSteps');
        Route::post('steps/{step}/toggle', 'toggleStep')->whereNumber('step');
        Route::delete('steps/{step}', 'destroyStep')->whereNumber('step');
    });
});
Route::controller(BudgetController::class)->middleware('can:spending.approve')->group(function () {
    Route::get('budgets', 'index');
    Route::post('budgets', 'store')->middleware('can:finance.manage');
    Route::delete('budgets/{budget}', 'destroy')->middleware('can:finance.manage');
});
Route::controller(LeaveController::class)->group(function () {
    Route::get('leave', 'index');
    Route::post('leave', 'store');
    Route::put('leave/{leave}', 'update');
    Route::post('leave/{leave}/revoke', 'revoke');
    Route::post('leave/{leave}/decide', 'decide');
    Route::post('leave/{leave}/cancel', 'cancel');
    Route::post('leave-types', 'storeType')->middleware('can:people.manage');
    Route::put('leave-types/{type}', 'updateType')->middleware('can:people.manage');
    Route::delete('leave-types/{type}', 'destroyType')->middleware('can:people.manage');
    Route::post('leave-adjustments', 'storeAdjustment')->middleware('can:people.manage');
    Route::delete('leave-adjustments/{adjustment}', 'destroyAdjustment')->middleware('can:people.manage');
});

// Payroll. Only paid payslips of their own are open to everyone.
Route::get('my-pay', [PayrollController::class, 'mine']);
Route::get('payslips/{payslip}/pdf', [PayrollController::class, 'payslipPdf']);
Route::controller(OvertimeController::class)->group(function () {
    Route::get('overtime', 'index');
    Route::post('overtime', 'store');
    Route::put('overtime/{overtime}', 'update');
    Route::post('overtime/{overtime}/decide', 'decide');
    Route::post('overtime/{overtime}/cancel', 'cancel');
});
Route::controller(LoanController::class)->group(function () {
    Route::get('loans', 'index');
    Route::post('loans', 'store');
    Route::put('loans/{loan}', 'update');
    Route::post('loans/{loan}/decide', 'decide');
    Route::post('loans/{loan}/cancel', 'cancel');
    Route::middleware('can:payroll.manage')->group(function () {
        Route::post('loans/{loan}/pay-out', 'payOut');
        Route::post('loans/{loan}/repayments', 'repay');
        Route::delete('loans/{loan}/repayments/{repayment}', 'destroyRepayment');
    });
});
Route::prefix('payroll')->middleware('can:payroll.view')->group(function () {
    Route::controller(PayrollController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('years/{year}', 'annual')->whereNumber('year');
        Route::get('rates', 'rates');
        Route::get('runs/{run}', 'show');
        Route::get('runs/{run}/export/{report}', 'export');
        Route::get('payslips/{payslip}', 'payslip');
        Route::middleware('can:payroll.manage')->group(function () {
            Route::put('rates', 'updateRates');
            Route::post('runs', 'store');
            Route::post('runs/{run}/calculate', 'calculate');
            Route::post('runs/{run}/submit', 'submit');
            Route::post('runs/{run}/pay', 'pay');
            Route::delete('runs/{run}', 'destroy');
            Route::post('runs/{run}/adjustments', 'storeAdjustment');
            Route::put('runs/{run}/adjustments/{adjustment}', 'updateAdjustment')->withoutScopedBindings();
            Route::delete('runs/{run}/adjustments/{adjustment}', 'destroyAdjustment')->withoutScopedBindings();
        });
        Route::middleware('can:payroll.approve')->group(function () {
            Route::post('runs/{run}/decide', 'decide');
            Route::post('runs/{run}/reopen', 'reopen');
        });
    });
    Route::controller(PayEmployeeController::class)->group(function () {
        Route::get('employees', 'index');
        Route::get('employees/import-template', 'importTemplate');
        Route::post('employees/import', 'import')->middleware('can:payroll.manage');
        Route::get('employees/{user}', 'show');
        Route::get('salaries', 'salaries');
        Route::post('salaries/decide', 'decide')->middleware('can:payroll.approve');
        Route::middleware('can:payroll.manage')->group(function () {
            Route::put('employees/{user}', 'update');
            Route::post('employees/{user}/salaries', 'propose');
            Route::post('employees/{user}/components', 'storeComponent');
            Route::put('employees/{user}/components/{component}', 'updateComponent')->withoutScopedBindings();
            Route::delete('employees/{user}/components/{component}', 'destroyComponent')->withoutScopedBindings();
            Route::post('salaries/review', 'review');
            Route::delete('salaries/{revision}', 'withdraw');
        });
    });
    Route::controller(PayStructureController::class)->group(function () {
        Route::get('structure', 'index');
        Route::middleware('can:payroll.manage')->group(function () {
            Route::post('grades', 'storeGrade');
            Route::put('grades/{grade}', 'updateGrade');
            Route::delete('grades/{grade}', 'destroyGrade');
            Route::post('grades/{grade}/components', 'attach');
            Route::delete('grades/{grade}/components/{component}', 'detach')->withoutScopedBindings();
            Route::post('components', 'storeComponent');
            Route::put('components/{component}', 'updateComponent');
            Route::delete('components/{component}', 'destroyComponent');
        });
    });
});

// Finance
Route::controller(ExpenseController::class)->group(function () {
    Route::get('expenses', 'index');
    Route::post('expenses', 'store');
    Route::put('expenses/{expense}', 'update');
    Route::delete('expenses/{expense}', 'destroy');
    Route::post('expenses/{expense}/decide', 'decide');
    Route::post('expenses/{expense}/cancel', 'cancel');
    Route::post('expenses/{expense}/pay', 'pay')->middleware('can:finance.manage');
    Route::post('expenses/{expense}/unpay', 'unpay')->middleware('can:finance.manage');
});
Route::prefix('purchases')->group(function () {
    Route::controller(PurchaseReportController::class)->middleware('can:spending.approve')->group(function () {
        Route::get('report', 'index');
        Route::get('report/export', 'export');
        Route::put('rules', 'rules')->middleware('can:finance.manage');
    });
    Route::controller(PurchaseOrderController::class)->group(function () {
        Route::get('orders', 'index');
        Route::get('orders/{order}', 'show')->whereNumber('order');
        Route::get('orders/{order}/pdf', 'pdf');
        Route::get('receipts', 'receipts');
        Route::get('receipts/{receipt}/pdf', 'receiptPdf');
        Route::post('orders/{order}/receive', 'receive');
        Route::post('receipts/{receipt}/undo', 'undoReceipt');
        Route::post('orders/{order}/decide', 'decide')->middleware('can:spending.approve');
        Route::middleware('can:finance.manage')->group(function () {
            Route::get('orders/create', 'create');
            Route::post('orders', 'store');
            Route::get('orders/{order}/edit', 'edit');
            Route::put('orders/{order}', 'update');
            Route::delete('orders/{order}', 'destroy');
            Route::post('orders/{order}/submit', 'submit');
            Route::post('orders/{order}/withdraw', 'withdraw');
            Route::post('orders/{order}/issue', 'issue')->middleware('throttle:20,1');
            Route::post('orders/{order}/email', 'email')->middleware('throttle:20,1');
            Route::post('orders/{order}/revise', 'revise');
            Route::post('orders/{order}/cancel', 'cancel');
            Route::post('orders/{order}/close', 'close');
            Route::post('orders/{order}/files', 'attach');
            Route::delete('orders/{order}/files/{file}', 'detach')->whereNumber('file');
        });
    });
    Route::controller(SupplierQuoteController::class)->middleware('can:finance.manage')->group(function () {
        Route::post('{purchase}/ask', 'ask')->middleware('throttle:20,1');
        Route::post('{purchase}/quotes', 'store');
        Route::delete('{purchase}/quotes/{quote}', 'destroy');
        Route::get('{purchase}/quotes/{quote}/pdf', 'pdf');
    });
    Route::controller(PurchaseController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('{purchase}', 'show')->whereNumber('purchase');
        Route::put('{purchase}', 'update');
        Route::delete('{purchase}', 'destroy');
        Route::post('{purchase}/decide', 'decide');
        Route::post('{purchase}/cancel', 'cancel');
        Route::post('{purchase}/finish', 'finish');
        Route::post('{purchase}/files', 'attach');
        Route::delete('{purchase}/files/{file}', 'detach')->whereNumber('file');
    });
});
Route::controller(FinanceController::class)->middleware('can:finance.view')->group(function () {
    Route::get('finance', 'index');
    Route::get('ageing', 'ageing');
    Route::get('ageing/export', 'exportAgeing');
    Route::get('finance-report', 'report');
    Route::get('finance-report/export', 'exportReport');
    Route::get('clients/{client}/statement', 'statement');
    Route::post('clients/{client}/statement', 'emailStatement')->middleware('can:finance.manage', 'throttle:20,1');
    Route::put('finance/close', 'close')->middleware('can:finance.manage');
});
Route::controller(AccountController::class)->middleware('can:finance.view')->group(function () {
    Route::get('accounts', 'index');
    Route::get('accounts/{account}', 'show')->whereNumber('account');
    Route::get('accounts/{account}/export', 'export');
    Route::middleware('can:finance.manage')->group(function () {
        Route::post('accounts', 'store');
        Route::post('accounts/transfer', 'transfer');
        Route::put('accounts/{account}', 'update');
        Route::delete('accounts/{account}', 'destroy');
        Route::post('accounts/{account}/entries', 'storeEntry');
        Route::post('accounts/{account}/check', 'check');
        Route::put('account-entries/{entry}', 'updateEntry');
        Route::delete('account-entries/{entry}', 'destroyEntry');
    });
});
Route::controller(BillController::class)->prefix('bills')->group(function () {
    // Whoever approves spending sees the bills; only finance changes them.
    Route::middleware('can:spending.approve')->group(function () {
        Route::get('/', 'index');
        Route::get('{bill}', 'show')->whereNumber('bill');
        Route::post('{bill}/decide', 'decide');
    });
    Route::middleware('can:finance.manage')->group(function () {
        Route::get('create', 'create');
        Route::post('/', 'store');
        Route::get('{bill}/edit', 'edit');
        Route::put('{bill}', 'update');
        Route::delete('{bill}', 'destroy');
        Route::post('{bill}/cancel', 'cancel');
        Route::post('{bill}/repeat', 'repeat');
        Route::post('{bill}/payments', 'pay');
        Route::delete('{bill}/payments/{payment}', 'destroyPayment')->whereNumber('payment');
        Route::post('{bill}/files', 'attach');
        Route::delete('{bill}/files/{file}', 'detach')->whereNumber('file');
    });
});
Route::controller(SupplierController::class)->middleware('can:finance.manage')->prefix('suppliers')->group(function () {
    Route::get('/', 'index');
    Route::post('/', 'store');
    Route::get('{supplier}', 'show');
    Route::put('{supplier}', 'update');
    Route::post('{supplier}/block', 'block');
    Route::delete('{supplier}', 'destroy');
});
Route::controller(RecurringInvoiceController::class)->middleware('can:finance.manage')->prefix('recurring-invoices')->group(function () {
    Route::get('/', 'index');
    Route::get('create', 'create');
    Route::post('/', 'store');
    Route::get('{plan}/edit', 'edit');
    Route::put('{plan}', 'update');
    Route::post('{plan}/toggle', 'toggle');
    Route::delete('{plan}', 'destroy');
});
Route::controller(CreditNoteController::class)->middleware('can:finance.manage')->group(function () {
    Route::post('invoices/{invoice}/credit-notes', 'store');
    Route::get('credit-notes/{note}/pdf', 'pdf');
    Route::post('credit-notes/{note}/cancel', 'cancel');
    Route::post('credit-notes/{note}/refund', 'refund');
    Route::delete('credit-notes/{note}/refund', 'undoRefund');
});
Route::controller(InvoiceController::class)->middleware('can:finance.manage')->prefix('invoices')->group(function () {
    Route::get('/', 'index');
    Route::get('create', 'create');
    Route::post('/', 'store');
    Route::get('{invoice}', 'show');
    Route::get('{invoice}/edit', 'edit');
    Route::put('{invoice}', 'update');
    Route::post('{invoice}/status', 'status');
    Route::post('{invoice}/payments', 'pay');
    Route::get('{invoice}/pdf', 'pdf');
    Route::post('{invoice}/email', 'email')->middleware('throttle:20,1');
    Route::delete('{invoice}', 'destroy');
    Route::delete('{invoice}/payments/{payment}', 'destroyPayment')->whereNumber('payment');
    Route::get('{invoice}/payments/{payment}/receipt', 'receipt')->whereNumber('payment');
});

// Clients
Route::middleware('can:crm.manage')->group(function () {
    Route::controller(CrmController::class)->group(function () {
        Route::get('crm', 'overview');
        Route::get('clients/{client}/history', 'history');
        Route::post('crm/tags/{on}/{id}', 'tag')->whereNumber('id');
        Route::delete('crm/tags/{on}/{id}/{tag}', 'untag')->whereNumber('id');
        Route::post('crm/segments', 'storeSegment');
        Route::put('crm/segments/{segment}', 'updateSegment');
        Route::delete('crm/segments/{segment}', 'destroySegment');
        Route::middleware('can:crm.admin')->group(function () {
            Route::get('crm/duplicates', 'duplicates');
            Route::post('crm/duplicates/merge', 'merge');
            Route::post('crm/duplicates/different', 'different');
        });
    });
    Route::controller(CrmEmailController::class)->group(function () {
        Route::get('crm/emails', 'index');
        Route::get('crm/emails/{email}', 'show')->whereNumber('email');
        Route::post('crm/emails/write/{on}/{id}', 'write')->whereNumber('id')->middleware('throttle:30,1,crm-mail');
        Route::post('crm/emails/{email}/answer', 'answer')->whereNumber('email')->middleware('throttle:30,1,crm-mail');
        Route::post('crm/emails/{email}/again', 'again')->whereNumber('email')->middleware('throttle:30,1,crm-mail');
        Route::post('crm/emails/{email}/unread', 'unread')->whereNumber('email');
        Route::post('crm/mailings/out', 'out');
        Route::post('crm/mailings/back', 'back');
        Route::get('crm/templates', 'templates');
        Route::post('crm/templates', 'storeTemplate');
        Route::put('crm/templates/{template}', 'updateTemplate');
        Route::delete('crm/templates/{template}', 'destroyTemplate');
    });
    Route::controller(CampaignController::class)->prefix('crm/campaigns')->group(function () {
        Route::get('/', 'index');
        Route::get('create', 'create');
        Route::post('/', 'store');
        Route::post('audience', 'audience');
        Route::get('{campaign}', 'show')->whereNumber('campaign');
        Route::get('{campaign}/edit', 'edit');
        Route::put('{campaign}', 'update');
        Route::delete('{campaign}', 'destroy');
        Route::post('{campaign}/copy', 'copy');
        Route::post('{campaign}/test', 'test')->middleware('throttle:10,1,crm-mail');
        Route::get('{campaign}/export', 'export');
        // Writing to hundreds of people at once is for those who set up sales.
        Route::middleware('can:crm.admin')->group(function () {
            Route::post('{campaign}/start', 'start');
            Route::post('{campaign}/pause', 'pause');
            Route::post('{campaign}/resume', 'resume');
            Route::post('{campaign}/cancel', 'cancel');
        });
    });
    Route::controller(AutomationController::class)->group(function () {
        Route::post('crm/runs/{on}/{id}', 'start')->whereNumber('id');
        Route::post('crm/runs/{run}/stop', 'stop')->whereNumber('run');
        Route::prefix('crm/automation')->middleware('can:crm.admin')->group(function () {
            Route::get('/', 'index');
            Route::post('assign', 'storeAssign');
            Route::put('assign/{rule}', 'updateAssign');
            Route::delete('assign/{rule}', 'destroyAssign');
            Route::post('assign/{rule}/up', 'upAssign');
            Route::post('score', 'storeScore');
            Route::put('score/{rule}', 'updateScore');
            Route::delete('score/{rule}', 'destroyScore');
            Route::post('sequences', 'storeSequence');
            Route::get('sequences/{sequence}', 'sequence');
            Route::put('sequences/{sequence}', 'updateSequence');
            Route::delete('sequences/{sequence}', 'destroySequence');
        });
    });
    Route::controller(CrmSetupController::class)->prefix('crm/setup')->middleware('can:crm.admin')->group(function () {
        Route::get('/', 'index');
        Route::post('pipelines', 'storePipeline');
        Route::put('pipelines/{pipeline}', 'updatePipeline');
        Route::delete('pipelines/{pipeline}', 'destroyPipeline');
        Route::post('pipelines/{pipeline}/stages', 'storeStage');
        Route::put('stages/{stage}', 'updateStage');
        Route::post('stages/{stage}/move', 'moveStage');
        Route::delete('stages/{stage}', 'destroyStage');
        Route::post('fields', 'storeField');
        Route::put('fields/{field}', 'updateField');
        Route::delete('fields/{field}', 'destroyField');
        Route::middleware('can:settings.manage')->group(function () {
            Route::put('mail', 'saveMail');
            Route::post('mail/test', 'testMail');
        });
        Route::put('tags/{tag}', 'updateTag');
        Route::delete('tags/{tag}', 'destroyTag');
    });
    Route::controller(DealController::class)->prefix('deals')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('export', 'export');
        Route::get('{deal}', 'show')->whereNumber('deal');
        Route::put('{deal}', 'update');
        Route::delete('{deal}', 'destroy');
        Route::post('{deal}/move', 'move');
        Route::post('{deal}/files', 'attach');
        Route::delete('{deal}/files/{file}', 'detach')->whereNumber('file');
    });
    Route::controller(ClientController::class)->middleware('can:crm.admin')->group(function () {
        Route::get('clients/import-template', 'importTemplate');
        Route::post('clients/import', 'import');
    });
    Route::controller(LeadController::class)->prefix('leads')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('export', 'export');
        Route::get('import-template', 'importTemplate');
        Route::post('import', 'import');
        Route::get('{lead}', 'show')->whereNumber('lead');
        Route::put('{lead}', 'update');
        Route::delete('{lead}', 'destroy');
        Route::post('{lead}/move', 'move');
        Route::post('{lead}/convert', 'convert');
        Route::post('{lead}/files', 'attach');
        Route::delete('{lead}/files/{file}', 'detach')->whereNumber('file');
    });
    Route::controller(SalesActivityController::class)->prefix('follow-ups')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::put('{activity}', 'update');
        Route::post('{activity}/toggle', 'toggle');
        Route::delete('{activity}', 'destroy');
    });
    Route::controller(QuotationController::class)->prefix('quotations')->group(function () {
        Route::get('/', 'index');
        Route::get('create', 'create');
        Route::post('/', 'store');
        Route::get('{quotation}', 'show');
        Route::get('{quotation}/edit', 'edit');
        Route::put('{quotation}', 'update');
        Route::delete('{quotation}', 'destroy');
        Route::post('{quotation}/send', 'send');
        Route::post('{quotation}/email', 'email')->middleware('throttle:20,1');
        Route::post('{quotation}/decide', 'decide');
        Route::post('{quotation}/revise', 'revise');
        Route::post('{quotation}/invoice', 'invoice');
        Route::get('{quotation}/pdf', 'pdf');
    });
    Route::controller(SalesReportController::class)->group(function () {
        Route::get('sales-report', 'index');
        Route::post('sales-targets', 'storeTarget');
        Route::delete('sales-targets/{user}/{year}', 'destroyTargets')->whereNumber('year');
        Route::get('price-list', 'prices');
        Route::post('price-list', 'storePrice');
        Route::put('price-list/{price}', 'updatePrice');
        Route::delete('price-list/{price}', 'destroyPrice');
    });
    Route::controller(ClientController::class)->group(function () {
        Route::get('clients', 'clients');
        Route::get('clients/export', 'export');
        Route::get('contacts', 'contacts');
        Route::post('clients', 'storeClient');
        Route::get('clients/{client}', 'client')->whereNumber('client');
        Route::put('clients/{client}', 'updateClient');
        Route::delete('clients/{client}', 'destroyClient');
        Route::post('clients/{client}/files', 'attach');
        Route::delete('clients/{client}/files/{file}', 'detach')->whereNumber('file');
        Route::post('clients/{client}/contacts', 'storeContact');
        Route::put('contacts/{contact}', 'updateContact');
        Route::delete('contacts/{contact}', 'destroyContact');
    });
});

// Finance and directors read contracts; sales prepares them.
Route::controller(ContractController::class)->group(function () {
    Route::get('contracts', 'index');
    Route::get('contracts/export', 'export');
    Route::get('contracts/{contract}', 'show')->whereNumber('contract');
    Route::get('contracts/{contract}/pdf', 'pdf');
    Route::post('contracts/{contract}/decide', 'decide');
    Route::middleware('can:crm.manage')->group(function () {
        Route::get('contracts/create', 'create');
        Route::post('contracts', 'store');
        Route::get('contracts/{contract}/edit', 'edit');
        Route::put('contracts/{contract}', 'update');
        Route::delete('contracts/{contract}', 'destroy');
        Route::post('contracts/{contract}/email', 'email')->middleware('throttle:20,1');

        foreach (['submit', 'send', 'answer', 'extend', 'reopen', 'withdraw', 'renew', 'terminate', 'assign'] as $action) {
            Route::post("contracts/{contract}/{$action}", $action);
        }

        Route::post('contracts/{contract}/files', 'attach');
        Route::delete('contracts/{contract}/files/{file}', 'detach')->whereNumber('file');
        Route::get('contract-templates', 'templates');
        Route::post('contract-templates', 'storeTemplate');
        Route::put('contract-templates/{template}', 'updateTemplate');
        Route::delete('contract-templates/{template}', 'destroyTemplate');
    });
});

// Support. Everybody opens the tickets they were given or follow; the controller checks each one.
Route::prefix('support')->group(function () {
    Route::controller(TicketController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('export', 'export');
        Route::get('{ticket}', 'show')->whereNumber('ticket');
        Route::put('{ticket}', 'update')->whereNumber('ticket');
        Route::post('{ticket}/messages', 'reply')->middleware('throttle:60,1');
        Route::post('{ticket}/status', 'status');
        Route::post('{ticket}/watch', 'watch');
        Route::post('{ticket}/task', 'task');
        Route::post('{ticket}/times', 'logTime');
        Route::delete('{ticket}/times/{time}', 'removeTime');
        Route::middleware('can:support.manage')->group(function () {
            Route::post('/', 'store');
            Route::post('{ticket}/assign', 'assign');
            Route::post('{ticket}/merge', 'merge');
            Route::delete('{ticket}', 'destroy');
        });
    });
    Route::controller(SupportDeskController::class)->middleware('can:support.manage')->group(function () {
        Route::get('report', 'report');
        Route::get('report/export', 'export');
        Route::get('settings', 'settings');
        Route::put('settings/hours', 'saveHours');
        Route::put('settings/mailbox', 'saveMailbox')->middleware('can:settings.manage');
        Route::post('settings/mailbox/test', 'testMailbox')->middleware('can:settings.manage', 'throttle:10,1');
        Route::post('settings/policies', 'storePolicy');
        Route::put('settings/policies/{policy}', 'updatePolicy');
        Route::delete('settings/policies/{policy}', 'destroyPolicy');
        Route::post('settings/replies', 'storeReply');
        Route::put('settings/replies/{reply}', 'updateReply');
        Route::delete('settings/replies/{reply}', 'destroyReply');
    });
});

// Documents and assets
Route::controller(DocumentController::class)->group(function () {
    Route::get('documents', 'index');
    Route::post('folders/{folder}/documents', 'store');
    Route::get('documents/{document}', 'show');
    Route::put('documents/{document}', 'update');
    Route::post('documents/{document}/signers', 'askSignatures');
    Route::delete('documents/{document}/signers/{signer}', 'withdrawSigner')->whereNumber('signer');
    Route::post('documents/{document}/sign', 'sign');
    Route::get('documents/{document}/signatures', 'signatures');
    Route::post('documents/{document}/versions', 'version');
    Route::delete('documents/{document}', 'destroy');
    Route::middleware('can:documents.manage')->group(function () {
        Route::post('folders', 'storeFolder');
        Route::put('folders/{folder}', 'updateFolder');
        Route::delete('folders/{folder}', 'destroyFolder');
    });
});
Route::controller(AssetController::class)->group(function () {
    Route::get('assets', 'index');
    Route::get('my-equipment', 'mine');
    Route::post('asset-assignments/{assignment}/accept', 'accept');
    Route::middleware('can:assets.manage')->group(function () {
        Route::post('assets', 'store');
        Route::get('assets/labels', 'labels');
        Route::get('assets/export', 'export');
        Route::get('assets/{asset}', 'show')->whereNumber('asset');
        Route::put('assets/{asset}', 'update');
        Route::delete('assets/{asset}', 'destroy');
        Route::post('assets/{asset}/assign', 'assign');
        Route::post('assets/{asset}/return', 'giveBack');
        Route::post('assets/{asset}/lost', 'lost');
        Route::post('assets/{asset}/found', 'found');
        Route::post('assets/{asset}/dispose', 'dispose');
        Route::post('assets/{asset}/files', 'attach');
        Route::delete('assets/{asset}/files/{attachment}', 'detach')->withoutScopedBindings();
    });
});
Route::controller(AssetCareController::class)->group(function () {
    Route::get('asset-requests', 'requests');
    Route::post('asset-requests', 'storeRequest');
    Route::put('asset-requests/{item}', 'updateRequest');
    Route::post('asset-requests/{item}/decide', 'decideRequest');
    Route::post('asset-requests/{item}/cancel', 'cancelRequest');
    Route::post('assets/{asset}/report', 'report');
    Route::middleware('can:assets.manage')->group(function () {
        Route::get('asset-maintenance', 'maintenance');
        Route::post('asset-maintenance', 'storeMaintenance');
        Route::put('asset-maintenance/{job}', 'updateMaintenance');
        Route::delete('asset-maintenance/{job}', 'destroyMaintenance');
        Route::get('asset-audits', 'audits');
        Route::post('asset-audits', 'startAudit');
        Route::get('asset-audits/{audit}', 'audit');
        Route::put('asset-audits/{audit}/items/{item}', 'check')->withoutScopedBindings();
        Route::post('asset-audits/{audit}/close', 'closeAudit');
        Route::delete('asset-audits/{audit}', 'destroyAudit');
        Route::get('asset-setup', 'setup');
        Route::post('asset-categories', 'storeCategory');
        Route::put('asset-categories/{category}', 'updateCategory');
        Route::delete('asset-categories/{category}', 'destroyCategory');
        Route::post('locations', 'storeLocation');
        Route::put('locations/{location}', 'updateLocation');
        Route::delete('locations/{location}', 'destroyLocation');
    });
});
Route::controller(StockController::class)->prefix('stock')->middleware('can:assets.manage')->group(function () {
    Route::get('/', 'index');
    Route::post('/', 'store');
    Route::put('{item}', 'update');
    Route::delete('{item}', 'destroy');
    Route::post('{item}/move', 'move');
});

// Office
Route::controller(ApprovalController::class)->prefix('approvals')->group(function () {
    Route::get('/', 'index');
    Route::get('mine', 'mine');
    Route::get('decided', 'decided');
    Route::post('away', 'storeAway');
    Route::delete('away/{away}', 'destroyAway');
    Route::middleware('can:settings.manage')->group(function () {
        Route::get('levels', 'levels');
        Route::put('levels/{type}', 'saveLevels');
    });
    Route::get('{type}/{id}', 'show')->whereNumber('id');
    Route::post('{type}/{id}/decide', 'decide')->whereNumber('id');
    Route::get('{type}/{id}/pdf', 'pdf')->whereNumber('id');
});
Route::controller(SignatureController::class)->prefix('my-signature')->group(function () {
    Route::get('/', 'index');
    Route::post('/', 'store');
    Route::delete('/', 'destroy');
});
Route::get('calendar', [CalendarController::class, 'index']);
Route::controller(MeetingController::class)->group(function () {
    Route::get('meetings', 'index');
    Route::post('meetings', 'store');
    Route::get('meetings/check', 'check');
    Route::get('meetings/rooms', 'rooms');
    Route::post('meetings/actions/{action}/toggle', 'toggleAction');
    Route::delete('meetings/actions/{action}', 'destroyAction');
    Route::prefix('meetings/{meeting}')->whereNumber('meeting')->group(function () {
        Route::get('/', 'show');
        Route::put('/', 'update');
        Route::delete('/', 'destroy');
        Route::post('answer', 'answer');
        Route::post('attendance', 'attendance');
        Route::put('minutes', 'minutes');
        Route::post('minutes/send', 'sendMinutes');
        Route::post('actions', 'storeAction');
        Route::post('guests', 'storeGuest');
        Route::delete('guests/{guest}', 'destroyGuest')->scopeBindings();
        Route::post('files', 'attach');
        Route::delete('files/{file}', 'detach')->whereNumber('file');
        Route::get('calendar-file', 'calendarFile');
    });
    Route::middleware('can:office.manage')->group(function () {
        Route::post('rooms', 'storeRoom');
        Route::put('rooms/{room}', 'updateRoom');
        Route::delete('rooms/{room}', 'destroyRoom');
    });
});
// Everybody has their own guests, messages and parcels. The desk itself is for the reception.
Route::controller(VisitorController::class)->prefix('visitors')->group(function () {
    Route::get('/', 'index');
    Route::post('/', 'store');
    Route::put('{visitor}', 'update');
    Route::delete('{visitor}', 'destroy');
    Route::post('{visitor}/answer', 'answer');
    Route::post('messages/{message}/done', 'finishMessage');
});
Route::controller(ReceptionController::class)->prefix('reception')->middleware('can:reception.manage')->group(function () {
    Route::get('/', 'index');
    Route::get('lookup', 'lookup');
    Route::get('inside', 'inside');
    Route::get('people', 'people');
    Route::get('visits', 'visits');
    Route::get('visits/export', 'export');
    Route::post('visitors', 'walkIn');
    Route::post('visitors/{visitor}/in', 'checkIn');
    Route::post('visitors/{visitor}/out', 'checkOut');
    Route::get('visitors/{visitor}/badge', 'badge');
    Route::get('messages', 'messages');
    Route::post('messages', 'storeMessage');
    Route::put('messages/{message}', 'updateMessage');
    Route::delete('messages/{message}', 'destroyMessage');
    Route::get('parcels', 'parcels');
    Route::post('parcels', 'storeParcel');
    Route::put('parcels/{parcel}', 'updateParcel');
    Route::post('parcels/{parcel}/done', 'finishParcel');
    Route::delete('parcels/{parcel}', 'destroyParcel');
});
Route::controller(OfficeController::class)->group(function () {
    Route::get('announcements', 'announcements');
    Route::middleware('can:office.manage')->group(function () {
        Route::post('announcements', 'storeAnnouncement');
        Route::put('announcements/{announcement}', 'updateAnnouncement');
        Route::delete('announcements/{announcement}', 'destroyAnnouncement');
    });
    Route::get('notifications', 'notifications');
    Route::post('notifications/read', 'readAll');
    Route::get('notifications/{notification}', 'openNotification');
});
Route::resource('posts', PostController::class)->only('index', 'store', 'update', 'destroy')->middleware('can:content.manage');
Route::resource('portfolio', PortfolioController::class)->only('index', 'store', 'update', 'destroy')->middleware('can:content.manage');
// Recruitment. Interviewers may be anybody, so InterviewController decides who sees what.
Route::middleware('can:careers.manage')->group(function () {
    Route::controller(VacancyController::class)->prefix('vacancies')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('{vacancy}', 'show');
        Route::put('{vacancy}', 'update');
        Route::delete('{vacancy}', 'destroy');
        Route::put('{vacancy}/questions', 'questions');
        Route::post('{vacancy}/toggle', 'toggle');
        Route::post('{vacancy}/reject-rest', 'rejectRest');
    });
    Route::redirect('vacancies/{vacancy}/applications', '/office/vacancies/{vacancy}'); // links in older notifications
    Route::controller(CandidateController::class)->prefix('candidates')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('export', 'export');
        Route::put('notes/{note}', 'updateNote');
        Route::delete('notes/{note}', 'destroyNote');
        Route::get('{candidate}', 'show');
        Route::put('{candidate}', 'update');
        Route::delete('{candidate}', 'destroy');
        Route::post('{candidate}/move', 'move');
        Route::post('{candidate}/reject', 'reject');
        Route::post('{candidate}/withdraw', 'withdraw');
        Route::post('{candidate}/employee', 'employ');
        Route::post('{candidate}/email', 'email')->middleware('throttle:20,1');
        Route::post('{candidate}/notes', 'storeNote');
        Route::post('{candidate}/files', 'attach');
        Route::delete('{candidate}/files/{file}', 'detach');
    });
    Route::controller(InterviewController::class)->group(function () {
        Route::post('candidates/{candidate}/interviews', 'store');
        Route::put('interviews/{interview}', 'update');
        Route::post('interviews/{interview}/mark', 'mark');
        Route::delete('interviews/{interview}', 'destroy');
    });
    Route::controller(AssessmentController::class)->group(function () {
        Route::post('candidates/{candidate}/assessment', 'ask');
        Route::delete('candidates/{candidate}/assessment', 'withdraw');
        Route::post('vacancies/{vacancy}/assessments', 'askAll');
    });
    Route::controller(ApplicantController::class)->group(function () {
        Route::post('candidates/{candidate}/messages', 'write');
        Route::get('applicants', 'index');
        Route::get('applicants/{applicant}', 'show');
        Route::delete('applicants/{applicant}', 'destroy');
        Route::post('applicants/{applicant}/invite', 'invite')->middleware('throttle:20,1');
        Route::post('applicants/{applicant}/link', 'link')->middleware('throttle:20,1');
        Route::post('applicants/{applicant}/block', 'block');
    });
    Route::get('recruitment-report', [RecruitmentReportController::class, 'index']);
});
Route::controller(InterviewController::class)->prefix('interviews')->group(function () {
    Route::get('/', 'index');
    Route::get('{interview}', 'show');
    Route::post('{interview}/score', 'score');
});
// Departments put their results here. AssessmentController decides who sees which candidate.
Route::controller(AssessmentController::class)->prefix('assessments')->group(function () {
    Route::get('/', 'index');
    Route::get('template/{vacancy}', 'template');
    Route::post('import/{vacancy}', 'import');
    Route::get('{assessment}', 'show')->whereNumber('assessment');
    Route::post('{assessment}', 'submit')->whereNumber('assessment');
    Route::delete('{assessment}/files/{file}', 'detach')->whereNumber(['assessment', 'file']);
});
// Offers show pay, so only those who see salaries open them.
Route::controller(OfferController::class)->middleware('can:payroll.view')->group(function () {
    Route::get('offers', 'index');
    Route::get('offers/{offer}', 'show');
    Route::get('offers/{offer}/pdf', 'pdf');
    Route::post('offers/{offer}/decide', 'decide')->middleware('can:payroll.approve');
    Route::middleware('can:careers.manage')->group(function () {
        Route::post('candidates/{candidate}/offers', 'store');
        Route::put('offers/{offer}', 'update');
        Route::delete('offers/{offer}', 'destroy');
        Route::post('offers/{offer}/submit', 'submit');
        Route::post('offers/{offer}/send', 'send');
        Route::post('offers/{offer}/email', 'email')->middleware('throttle:20,1');
        Route::post('offers/{offer}/answer', 'answer');
        Route::post('offers/{offer}/extend', 'extend');
        Route::post('offers/{offer}/withdraw', 'withdraw');
    });
});
Route::controller(SettingController::class)->middleware('can:settings.manage')->prefix('settings')->group(function () {
    Route::get('/', 'index');
    Route::put('company', 'company');
    Route::put('mail', 'mail');
    Route::post('mail/test', 'testMail')->middleware('throttle:5,1');
});
Route::get('reports', [ReportController::class, 'index'])->middleware('can:reports.view');
Route::get('reports/{report}', [ReportController::class, 'export'])->middleware('can:reports.view');

Route::post('live', LiveController::class);

// The system itself
Route::controller(SystemController::class)->prefix('system')->group(function () {
    Route::post('errors/report', 'report')->middleware('throttle:errors');
    Route::middleware('can:settings.manage')->group(function () {
        Route::get('/', 'health');
        Route::post('jobs/{job}/retry', 'retry')->whereNumber('job');
        Route::delete('jobs/{job}', 'forget')->whereNumber('job');
        Route::get('errors', 'errors');
        Route::post('errors/{error}/resolve', 'resolve');
        Route::get('backups', 'backups');
        Route::post('backups', 'backup');
        Route::put('backups/settings', 'backupSettings');
        Route::post('backups/{backup}/check', 'checkBackup');
        Route::get('backups/{backup}/download', 'downloadBackup')->middleware('password.confirm');
        Route::delete('backups/{backup}', 'destroyBackup');
        Route::controller(LoginController::class)->prefix('login')->group(function () {
            Route::get('/', 'index');
            Route::put('/', 'limits');
            Route::post('blocks', 'block');
            Route::delete('blocks/{block}', 'lift');
        });
        Route::get('security', 'security');
        Route::put('security', 'rule');
    });
    Route::middleware('can:users.manage')->group(function () {
        Route::delete('security/{user}/two-factor', 'resetTwoFactor');
        Route::delete('security/{user}/sessions', 'endSessions');
    });
});
Route::controller(AuditController::class)->prefix('audit')->group(function () {
    Route::get('/', 'index');
    Route::get('export', 'export');
    Route::get('sign-ins', 'signIns');
});
