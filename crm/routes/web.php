<?php

use App\Http\Controllers\AuditController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Portal\CustomerPortalController;
use App\Http\Controllers\Portal\TransporterPortalController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\ComplianceController;
use App\Http\Controllers\CostSheetController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DetentionController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentSubmissionController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\JobController;
use App\Http\Controllers\GeneratedDocumentController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\JobEstimateController;
use App\Http\Controllers\JobInvoiceController;
use App\Http\Controllers\JobNoteController;
use App\Http\Controllers\JobVehicleController;
use App\Http\Controllers\LrRegisterController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\MilestoneController;
use App\Http\Controllers\ParkingController;
use App\Http\Controllers\PartyDocumentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SavedFilterController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TemplateController;
use App\Http\Controllers\TradeLaneController;
use App\Http\Controllers\TradePartyController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VendorBillController;
use Illuminate\Support\Facades\Route;

// Route::redirect() emits a root-relative Location header, which points
// outside the app when it is served from a subdirectory such as
// /operation_siam/crm/public. Redirecting to the named route instead keeps
// the base path.
Route::get('/', fn () => redirect()->route(auth()->user()?->isPortalUser() ? 'portal.home' : 'dashboard'))->name('home');

// Public: the app stores ask for a privacy policy link.
Route::view('privacy', 'privacy')->name('privacy');

// The app's first screen: staff or customer sign-in (a signed-in user is sent on to their home).
Route::get('app/start', \App\Http\Controllers\App\AppStartController::class)->name('app.start');

// ------------------------------------------------------------------ guest

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'show'])->name('login');
    Route::post('login', [LoginController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('login.store');

    // The mobile app trades its device token for a session after the phone's fingerprint check (app User-Agent only).
    Route::post('app/resume', \App\Http\Controllers\App\AppResumeController::class)->middleware('throttle:10,1')->name('app.resume');

    Route::get('two-factor', [TwoFactorController::class, 'challenge'])->name('two-factor.challenge');
    Route::post('two-factor', [TwoFactorController::class, 'verify'])->middleware('throttle:10,1')->name('two-factor.verify');

    // Customers have their own sign-in, sign-up and password pages under /customer, with their own look
    // (the same accounts underneath; staff keep /login).
    $customer = \App\Http\Controllers\Portal\CustomerAccountController::class;
    Route::get('customer/login', [$customer, 'login'])->name('customer.login');
    Route::post('customer/login', [LoginController::class, 'store'])->middleware('throttle:10,1')->name('customer.login.store');
    Route::get('customer/signup', [$customer, 'signupForm'])->name('customer.signup');
    Route::post('customer/signup', [$customer, 'signup'])->middleware('throttle:5,1')->name('customer.signup.store');
    Route::get('customer/signup/sent', [$customer, 'sent'])->name('customer.signup.sent');
    Route::get('customer/forgot-password', [$customer, 'forgot'])->name('customer.password.request');
    Route::post('customer/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('customer.password.email');
    Route::get('customer/reset-password/{token}', [$customer, 'resetForm'])->name('customer.password.reset');
    Route::post('customer/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1')->name('customer.password.store');

    // The first addresses, kept working for anyone who saved them.
    Route::get('portal/login', fn () => redirect()->route('customer.login', [], 301));
    Route::get('portal/signup', fn () => redirect()->route('customer.signup', [], 301));
    Route::get('portal/forgot-password', fn () => redirect()->route('customer.password.request', [], 301));

    Route::get('forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('reset-password/{token}', [PasswordResetController::class, 'form'])->name('password.reset');
    Route::post('reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1')->name('password.store');
});

// A customer confirms the email on a sign-up from the emailed link; the signature proves the address, and it expires.
Route::get('customer/signup/verify/{signup}', [\App\Http\Controllers\Portal\CustomerAccountController::class, 'verify'])
    ->middleware(['signed', 'throttle:20,1'])->whereNumber('signup')->name('customer.signup.verify');
// Links emailed before the move to /customer: a signature covers its exact address, so this one is kept as it was, not redirected.
Route::get('portal/signup/verify/{signup}', [\App\Http\Controllers\Portal\CustomerAccountController::class, 'verify'])
    ->middleware(['signed', 'throttle:20,1'])->whereNumber('signup')->name('customer.signup.verify.legacy');
Route::get('customer/terms', [\App\Http\Controllers\Portal\CustomerAccountController::class, 'terms'])->name('customer.terms');
// The same State / City lists the staff forms use (GeoNames, cached), for the public sign-up form; held to a lower rate.
Route::get('customer/geo/states', [\App\Http\Controllers\GeoLookupController::class, 'states'])->middleware('throttle:30,1')->name('customer.geo.states');
Route::get('customer/geo/cities', [\App\Http\Controllers\GeoLookupController::class, 'cities'])->middleware('throttle:30,1')->name('customer.geo.cities');
// An existing customer invited by staff chooses a password; the signature and expiry are the permission.
Route::get('customer/invitation/{user}', [\App\Http\Controllers\Portal\CustomerInvitationController::class, 'show'])
    ->middleware(['signed', 'throttle:20,1'])->whereNumber('user')->name('customer.invitation');
Route::post('customer/invitation/{user}', [\App\Http\Controllers\Portal\CustomerInvitationController::class, 'store'])
    ->middleware(['signed', 'throttle:10,1'])->whereNumber('user')->name('customer.invitation.store');
// A tracking link a customer shared with their buyer: the signature is the permission, and it expires.
Route::get('track/{job}', [\App\Http\Controllers\Portal\CustomerTrackingController::class, 'publicShow'])
    ->middleware(['signed', 'throttle:60,1'])->whereNumber('job')->name('tracking.public');
Route::get('portal/terms', fn () => redirect()->route('customer.terms', [], 301));

// A customer opens this from an emailed link; the signature is what lets them in, and it expires.
Route::get('q/{quotation}', [QuotationController::class, 'publicView'])->middleware(['signed', 'throttle:60,1'])->name('quotations.public');
Route::post('q/{quotation}/respond', [QuotationController::class, 'publicRespond'])->middleware(['signed', 'throttle:20,1'])->name('quotations.public.respond');

// ------------------------------------------------------------------ authenticated

Route::middleware(['auth', 'password.changed'])->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    // The mobile app's own endpoints (app User-Agent only).
    Route::prefix('app')->name('app.')->group(function () {
        Route::post('devices', [\App\Http\Controllers\App\AppDeviceController::class, 'store'])->middleware('throttle:10,1')->name('devices.store');
        Route::delete('devices/{device}', [\App\Http\Controllers\App\AppDeviceController::class, 'destroy'])->name('devices.destroy');
    });

    // Customer and transporter accounts. PortalGate keeps staff out of these and portal users out of everything else.
    Route::prefix('portal')->name('portal.')->middleware(\App\Http\Middleware\LogPortalDownloads::class)->group(function () {
        Route::get('/', function (Illuminate\Http\Request $request) {
            return $request->user()->role?->slug === App\Models\Role::CUSTOMER
                ? app(CustomerPortalController::class)->home($request)
                : app(TransporterPortalController::class)->home($request);
        })->name('home');

        Route::get('shipments', [CustomerPortalController::class, 'jobs_index'])->name('jobs');
        Route::get('shipments/{job}', [CustomerPortalController::class, 'job'])->whereNumber('job')->name('job');
        Route::get('shipments/{job}/download-all', [CustomerPortalController::class, 'zip'])->whereNumber('job')->middleware('throttle:10,1')->name('job.zip');
        Route::get('invoices', [CustomerPortalController::class, 'invoices_index'])->name('invoices');
        Route::get('invoices/{invoice}/pdf', [CustomerPortalController::class, 'invoicePdf'])->whereNumber('invoice')->name('invoices.pdf');
        Route::get('statement', [CustomerPortalController::class, 'statement'])->name('statement');
        Route::get('requests', [CustomerPortalController::class, 'requests'])->name('requests');
        Route::post('requests', [CustomerPortalController::class, 'storeRequest'])->middleware('throttle:20,1')->name('requests.store');
        Route::get('requests/files/{file}', [CustomerPortalController::class, 'requestFile'])->whereNumber('file')->name('requests.file');
        Route::get('documents/{document}', [CustomerPortalController::class, 'document'])->whereNumber('document')->name('documents.download');
        Route::get('lrs/{lr}/pdf', [CustomerPortalController::class, 'lrPdf'])->whereNumber('lr')->name('lr.pdf');
        Route::post('invoices/{invoice}/dispute', [CustomerPortalController::class, 'dispute'])->whereNumber('invoice')->middleware('throttle:10,1')->name('invoices.dispute');

        // Documents a customer sends on a shipment, and their queries and claims.
        $work = \App\Http\Controllers\Portal\CustomerWorkController::class;
        Route::post('shipments/{job}/uploads', [$work, 'upload'])->whereNumber('job')->middleware('throttle:20,1')->name('uploads.store');
        Route::get('uploads/{upload}/file', [$work, 'uploadFile'])->whereNumber('upload')->name('uploads.file');
        Route::post('payments', [$work, 'reportPayment'])->middleware('throttle:10,1')->name('payments.store');
        Route::get('payments/{advice}/file', [$work, 'paymentFile'])->whereNumber('advice')->name('payments.file');
        Route::get('queries', [$work, 'queries'])->name('queries');
        Route::get('queries/new', [$work, 'newQuery'])->name('queries.create');
        Route::post('queries', [$work, 'storeQuery'])->middleware('throttle:10,1')->name('queries.store');
        Route::get('queries/{query}', [$work, 'showQuery'])->whereNumber('query')->name('queries.show');
        Route::post('queries/{query}/reply', [$work, 'reply'])->whereNumber('query')->middleware('throttle:20,1')->name('queries.reply');
        Route::get('query-messages/{message}/attachment', [$work, 'attachment'])->whereNumber('message')->name('queries.attachment');

        // Which emails this login wants (account and security emails always go).
        Route::post('mail-preferences', function (Illuminate\Http\Request $request) {
            abort_unless($request->user()->role?->slug === App\Models\Role::CUSTOMER, 403);
            $on = array_intersect((array) $request->input('on', []), array_keys(App\Services\Mail\PortalMailer::PREFERENCES));
            $request->user()->update(['portal_mail_off' => array_values(array_diff(array_keys(App\Services\Mail\PortalMailer::PREFERENCES), $on))]);

            return back()->with('success', 'Your email choices are saved.');
        })->name('mail-preferences');
        // The company's status report: on/off, daily or weekly, and to whom.
        Route::post('status-report', [CustomerPortalController::class, 'statusReport'])->middleware('throttle:20,1')->name('status-report');
        // The notification bell.
        Route::get('notifications', [\App\Http\Controllers\Portal\PortalNotificationController::class, 'index'])->name('notifications');
        Route::get('notifications/{notification}', [\App\Http\Controllers\Portal\PortalNotificationController::class, 'open'])->whereNumber('notification')->name('notifications.open');
        Route::post('notifications/read-all', [\App\Http\Controllers\Portal\PortalNotificationController::class, 'readAll'])->name('notifications.read-all');
        // A renewed company (KYC) document, sent for review from the profile.
        Route::post('company-documents', [CustomerPortalController::class, 'companyDocument'])->middleware('throttle:10,1')->name('company-documents.store');

        // Quotations: see, download, accept or decline.
        $quotes = \App\Http\Controllers\Portal\CustomerQuotationController::class;
        Route::get('quotations', [$quotes, 'index'])->name('quotations');
        Route::get('quotations/{quotation}/pdf', [$quotes, 'pdf'])->whereNumber('quotation')->name('quotations.pdf');
        Route::post('quotations/{quotation}/respond', [$quotes, 'respond'])->whereNumber('quotation')->middleware('throttle:10,1')->name('quotations.respond');

        // Shipment tracking, and a shareable read-only link.
        $tracking = \App\Http\Controllers\Portal\CustomerTrackingController::class;
        Route::get('track', [$tracking, 'index'])->name('track');
        Route::get('track/{job}', [$tracking, 'show'])->whereNumber('job')->name('track.show');
        Route::post('track/{job}/share', [$tracking, 'share'])->whereNumber('job')->middleware('throttle:20,1')->name('track.share');

        // Self-service reports.
        $reports = \App\Http\Controllers\Portal\CustomerReportsController::class;
        Route::get('reports', [$reports, 'index'])->name('reports');
        Route::get('reports/shipments', [$reports, 'shipments'])->name('reports.shipments');
        Route::get('reports/status', [$reports, 'status'])->name('reports.status');
        Route::get('reports/lrs', [$reports, 'lrs'])->name('reports.lrs');
        Route::get('reports/performance', [$reports, 'performance'])->name('reports.performance');
        Route::get('reports/account', [$reports, 'account'])->name('reports.account');

        Route::get('trips', [TransporterPortalController::class, 'trips_index'])->name('trips');
        Route::get('bills', [TransporterPortalController::class, 'bills_index'])->name('bills');
    });

    // Personal saved filters for lists and reports.
    Route::post('saved-filters', [SavedFilterController::class, 'store'])->name('saved-filters.store');
    Route::delete('saved-filters/{filter}', [SavedFilterController::class, 'destroy'])->name('saved-filters.destroy');

    Route::get('password/change', [PasswordController::class, 'edit'])->name('password.change');
    Route::put('password/change', [PasswordController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('password.update');

    // The header search across jobs, LRs, invoices, quotations, customers and vendor bills (each group checks its own rights).
    Route::get('search', [\App\Http\Controllers\GlobalSearchController::class, 'index'])->name('search');

    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::post('profile/two-factor', [TwoFactorController::class, 'setup'])->name('two-factor.setup');
    Route::post('profile/two-factor/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:10,1')->name('two-factor.confirm');
    Route::post('profile/two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->middleware('throttle:6,1')->name('two-factor.recovery');
    Route::delete('profile/two-factor', [TwoFactorController::class, 'disable'])->middleware('throttle:6,1')->name('two-factor.disable');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('profile/push-preferences', [ProfileController::class, 'pushPreferences'])->name('profile.push-preferences');
    Route::post('profile/delete-request', [\App\Http\Controllers\AccountDeletionController::class, 'store'])->middleware('throttle:6,1')->name('profile.delete-request');

    // Emails a person sends by hand from a job, invoice, receipt, quotation or ledger screen, with a preview first.
    Route::get('emails/draft', [\App\Http\Controllers\EmailController::class, 'draft'])->name('emails.draft');
    Route::post('emails/send', [\App\Http\Controllers\EmailController::class, 'send'])->middleware('throttle:30,1')->name('emails.send');

    // State/city type-ahead (GeoNames) on party forms; both boxes stay plain text either way.
    Route::get('geo/states', [\App\Http\Controllers\GeoLookupController::class, 'states'])->middleware('throttle:60,1')->name('geo.states');
    Route::get('geo/cities', [\App\Http\Controllers\GeoLookupController::class, 'cities'])->middleware('throttle:60,1')->name('geo.cities');

    Route::get('dashboard', DashboardController::class)
        ->middleware('can:dashboard.view')
        ->name('dashboard');

    // Where a signed-in staff member lands from the "Customer Login" menu link: the customer sign-in address to open
    // in a private window (this browser is signed in as staff, so the customer page cannot open in it).
    Route::view('customer-login', 'customer-login')->middleware('can:dashboard.view')->name('customer-login.info');

    // -------------------------------------------------------------- operations

    Route::middleware('can:jobs.view')->group(function () {
        Route::get('jobs', [JobController::class, 'index'])->name('jobs.index');
        Route::get('jobs/create', [JobController::class, 'create'])->name('jobs.create');
        Route::post('jobs', [JobController::class, 'store'])->name('jobs.store');
        Route::get('jobs/{job}', [JobController::class, 'show'])->name('jobs.show');
        // The job's financial statement (cost sheet and invoice rights; download needs export too).
        Route::get('jobs/{job}/statement', [\App\Http\Controllers\JobStatementController::class, 'show'])->whereNumber('job')->name('jobs.statement');
        Route::get('jobs/{job}/statement/{format}', [\App\Http\Controllers\JobStatementController::class, 'download'])->whereNumber('job')->whereIn('format', ['xlsx', 'pdf'])->name('jobs.statement.download');
        Route::get('jobs/{job}/cover-sheet', [JobController::class, 'coverSheet'])->name('jobs.cover-sheet');
        Route::get('jobs/{job}/edit', [JobController::class, 'edit'])->name('jobs.edit');
        Route::put('jobs/{job}', [JobController::class, 'update'])->name('jobs.update');
        Route::patch('jobs/{job}/status', [JobController::class, 'updateStatus'])->name('jobs.status');
        Route::get('jobs/{job}/print/{document}', [\App\Http\Controllers\JobDocumentController::class, 'show'])->whereNumber('job')->name('jobs.print-document');
        Route::patch('jobs/{job}/clearance', [\App\Http\Controllers\ImportClearanceController::class, 'update'])->whereNumber('job')->name('clearance.update');
        Route::post('jobs/{job}/clearance/book-duty', [\App\Http\Controllers\ImportClearanceController::class, 'bookDuty'])->whereNumber('job')->name('clearance.book-duty');
        Route::get('booking-requests', [\App\Http\Controllers\BookingRequestController::class, 'index'])->name('booking-requests.index');
        Route::post('booking-requests/{bookingRequest}/decline', [\App\Http\Controllers\BookingRequestController::class, 'decline'])->whereNumber('bookingRequest')->name('booking-requests.decline');
        Route::get('booking-requests/files/{file}', [\App\Http\Controllers\BookingRequestController::class, 'file'])->whereNumber('file')->name('booking-requests.file');
        Route::delete('jobs/{job}', [JobController::class, 'destroy'])->name('jobs.destroy');
        Route::post('jobs/{job}/clone', [JobController::class, 'clone'])->name('jobs.clone');

        // The shipper's own invoice numbers for the job, and its internal notes.
        Route::post('jobs/{job}/shipper-invoices', [JobInvoiceController::class, 'store'])->name('job-invoices.store');
        Route::delete('shipper-invoices/{jobInvoice}', [JobInvoiceController::class, 'destroy'])->name('job-invoices.destroy');
        Route::post('jobs/{job}/estimates', [JobEstimateController::class, 'store'])->name('job-estimates.store');
        // The cost on the Cost and Sell tab: approve all waiting costs; bill scans on expenses (checked in the controller).
        Route::post('jobs/{job}/costs/approve-all', [\App\Http\Controllers\JobCostController::class, 'approveAll'])->whereNumber('job')->name('job-costs.approve-all');
        Route::post('expenses/{expense}/attachments', [\App\Http\Controllers\JobCostController::class, 'attach'])->whereNumber('expense')->name('expense-attachments.store');
        Route::get('expense-attachments/{attachment}', [\App\Http\Controllers\JobCostController::class, 'open'])->whereNumber('attachment')->name('expense-attachments.open');
        Route::delete('expense-attachments/{attachment}', [\App\Http\Controllers\JobCostController::class, 'detach'])->whereNumber('attachment')->name('expense-attachments.destroy');

        // The sell on the Cost and Sell tab: Admin's rate changes and extra charges; advances (checked in the controller).
        Route::post('jobs/{job}/sell/rate', [\App\Http\Controllers\JobSellController::class, 'changeRate'])->whereNumber('job')->name('job-sell.rate');
        Route::post('jobs/{job}/sell/rate/reset', [\App\Http\Controllers\JobSellController::class, 'resetRate'])->whereNumber('job')->name('job-sell.rate.reset');
        Route::post('jobs/{job}/sell/extra', [\App\Http\Controllers\JobSellController::class, 'addExtra'])->whereNumber('job')->name('job-sell.extra');
        Route::put('job-sell-changes/{change}', [\App\Http\Controllers\JobSellController::class, 'updateExtra'])->whereNumber('change')->name('job-sell.extra.update');
        Route::delete('job-sell-changes/{change}', [\App\Http\Controllers\JobSellController::class, 'removeExtra'])->whereNumber('change')->name('job-sell.extra.destroy');
        Route::post('jobs/{job}/advances', [\App\Http\Controllers\JobSellController::class, 'recordAdvance'])->whereNumber('job')->name('job-advances.store');
        Route::post('jobs/{job}/advances/apply', [\App\Http\Controllers\JobSellController::class, 'applyAdvances'])->whereNumber('job')->name('job-advances.apply');

        // Billing a job whose margin is negative: staff ask, Admin decides (checked in the controller).
        Route::get('billing-approvals', [\App\Http\Controllers\BillingApprovalController::class, 'index'])->name('billing-approvals.index');
        Route::post('jobs/{job}/billing-approval/request', [\App\Http\Controllers\BillingApprovalController::class, 'request'])->whereNumber('job')->name('billing-approvals.request');
        Route::post('jobs/{job}/billing-approval/decide', [\App\Http\Controllers\BillingApprovalController::class, 'decide'])->whereNumber('job')->name('billing-approvals.decide');
        Route::put('job-estimates/{estimate}', [JobEstimateController::class, 'update'])->name('job-estimates.update');
        Route::delete('job-estimates/{estimate}', [JobEstimateController::class, 'destroy'])->name('job-estimates.destroy');
        Route::post('jobs/{job}/notes', [JobNoteController::class, 'store'])->name('job-notes.store');
        Route::delete('job-notes/{note}', [JobNoteController::class, 'destroy'])->name('job-notes.destroy');

        Route::get('jobs/{job}/vehicles/create', [JobVehicleController::class, 'create'])->name('vehicles.create');
        Route::post('jobs/{job}/vehicles', [JobVehicleController::class, 'store'])->name('vehicles.store');
        Route::post('jobs/{job}/vehicles/bulk', [JobVehicleController::class, 'bulkStore'])->name('vehicles.bulk');
    });

    Route::get('fleet-expiry', [AlertController::class, 'fleet'])->middleware('can:vehicles.view')->name('fleet.expiry');

    // Vehicle Movement Status (also the former Milestone Updates page): opens for vehicles.view or milestones.view.
    Route::get('vehicles', [JobVehicleController::class, 'board'])->name('vehicles.board');

    Route::middleware('can:vehicles.view')->group(function () {
        Route::get('vehicles/{vehicle}/edit', [JobVehicleController::class, 'edit'])->name('vehicles.edit');
        Route::put('vehicles/{vehicle}', [JobVehicleController::class, 'update'])->name('vehicles.update');
        Route::post('vehicles/{vehicle}/delivery-proof', [\App\Http\Controllers\VehiclePodController::class, 'store'])->name('vehicles.pod');
        Route::delete('vehicles/{vehicle}', [JobVehicleController::class, 'destroy'])->name('vehicles.destroy');
    });

    Route::middleware('can:milestones.view')->group(function () {
        Route::get('milestones', [MilestoneController::class, 'index'])->name('milestones.index');
        Route::get('milestones/vehicle/{vehicle}', [MilestoneController::class, 'vehicle'])->name('milestones.vehicle');
        Route::put('milestones/{milestone}', [MilestoneController::class, 'update'])->name('milestones.update');
        Route::post('milestones/{milestone}/done', [MilestoneController::class, 'done'])->whereNumber('milestone')->name('milestones.done');
        Route::post('jobs/{job}/milestones/bulk', [MilestoneController::class, 'bulk'])->whereNumber('job')->name('milestones.bulk');
    });

    Route::middleware('can:lr.view')->group(function () {
        Route::get('lr', [LrRegisterController::class, 'index'])->name('lr.index');
        // The consignment note itself.
        Route::get('lr/create', [LrRegisterController::class, 'create'])->name('lr.create');
        Route::post('lr/drop-points', [\App\Http\Controllers\LrDropPointController::class, 'store'])->name('lr.drop-points.store');
        Route::get('lr/next-number', [LrRegisterController::class, 'nextNumber'])->name('lr.next-number');
        Route::get('lr/check-number', [LrRegisterController::class, 'checkNumber'])->name('lr.check-number');
        Route::get('lr/vehicle/{vehicle}', [LrRegisterController::class, 'vehicleDetails'])->whereNumber('vehicle')->name('lr.vehicle-details');
        Route::post('lr/document', [LrRegisterController::class, 'store2'])->name('lr.document.store');
        Route::get('lr/{lr}', [LrRegisterController::class, 'show'])->name('lr.show');
        Route::get('lr/{lr}/edit', [LrRegisterController::class, 'edit'])->name('lr.edit');
        Route::put('lr/{lr}', [LrRegisterController::class, 'update'])->name('lr.update');
        Route::get('lr/{lr}/print', [LrRegisterController::class, 'print'])->name('lr.print');
        Route::get('lr/{lr}/pdf', [LrRegisterController::class, 'pdf'])->name('lr.pdf');
        Route::patch('lr/{lr}/cancel', [LrRegisterController::class, 'cancel'])->name('lr.cancel');
        // A road truck's cost (transporter payment) and sell (customer rate), from the job's Cost and Sell tab.
        Route::get('jobs/{job}/lrs/{lr}/payment', [\App\Http\Controllers\LrPaymentController::class, 'edit'])->whereNumber(['job', 'lr'])->name('jobs.lr-payment');
        Route::put('jobs/{job}/lrs/{lr}/payment', [\App\Http\Controllers\LrPaymentController::class, 'update'])->whereNumber(['job', 'lr'])->name('jobs.lr-payment.update');

        // Party lookup behind the consignor and consignee pickers.
        Route::get('parties/form-data', [TradePartyController::class, 'formData'])->name('parties.form-data');
        Route::post('parties', [TradePartyController::class, 'store'])->name('parties.store');
    });

    // -------------------------------------------------------------- finance

    Route::middleware('can:detention.view')->group(function () {
        Route::get('detention/alerts', [AlertController::class, 'detention'])->name('detention.alerts');
        Route::get('detention', [DetentionController::class, 'index'])->name('detention.index');
        Route::get('detention/{detention}', [DetentionController::class, 'show'])->name('detention.show');
        Route::post('detention/{detention}/recalculate', [DetentionController::class, 'recalculate'])->name('detention.recalculate');
        Route::post('detention/{detention}/override', [DetentionController::class, 'override'])->name('detention.override');
        Route::delete('detention/{detention}/override', [DetentionController::class, 'clearOverride'])->name('detention.override.clear');
    });

    // -------------------------------------------------------------- quotations

    Route::middleware('can:quotations.view')->group(function () {
        Route::get('quotations', [QuotationController::class, 'index'])->name('quotations.index');
        Route::get('quotations/create', [QuotationController::class, 'create'])->name('quotations.create');
        Route::post('quotations', [QuotationController::class, 'store'])->name('quotations.store');
        Route::get('quotations/{quotation}', [QuotationController::class, 'show'])->name('quotations.show');
        Route::get('quotations/{quotation}/edit', [QuotationController::class, 'edit'])->name('quotations.edit');
        Route::put('quotations/{quotation}', [QuotationController::class, 'update'])->name('quotations.update');
        Route::delete('quotations/{quotation}', [QuotationController::class, 'destroy'])->name('quotations.destroy');
        Route::get('quotations/{quotation}/print', [QuotationController::class, 'print'])->name('quotations.print');
        Route::get('quotations/{quotation}/pdf', [QuotationController::class, 'pdf'])->name('quotations.pdf');
        Route::post('quotations/{quotation}/email', [QuotationController::class, 'email'])->name('quotations.email');
        Route::patch('quotations/{quotation}/status', [QuotationController::class, 'transition'])->name('quotations.status');
        Route::post('quotations/{quotation}/lines', [\App\Http\Controllers\QuotationLineController::class, 'store'])->whereNumber('quotation')->name('quotation-lines.store');
        Route::put('quotations/{quotation}/lines/{line}', [\App\Http\Controllers\QuotationLineController::class, 'update'])->whereNumber(['quotation', 'line'])->name('quotation-lines.update');
        Route::delete('quotations/{quotation}/lines/{line}', [\App\Http\Controllers\QuotationLineController::class, 'destroy'])->whereNumber(['quotation', 'line'])->name('quotation-lines.destroy');
        Route::post('quotations/{quotation}/rate-card', [QuotationController::class, 'addRateCard'])->whereNumber('quotation')->name('quotations.rate-card');
        Route::post('quotations/{quotation}/revise', [QuotationController::class, 'revise'])->name('quotations.revise');
        Route::get('quotations/{quotation}/convert', [QuotationController::class, 'convertForm'])->name('quotations.convert.form');
        Route::post('quotations/{quotation}/convert', [QuotationController::class, 'convert'])->name('quotations.convert');
    });

    // -------------------------------------------------------------- expenses

    Route::middleware('can:expenses.view')->group(function () {
        Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::get('jobs/{job}/expenses/create', [ExpenseController::class, 'create'])->name('expenses.create');
        Route::post('jobs/{job}/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::get('expenses/{expense}/edit', [ExpenseController::class, 'edit'])->name('expenses.edit');
        Route::put('expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
        Route::patch('expenses/{expense}/submit', [ExpenseController::class, 'submit'])->name('expenses.submit');
        Route::patch('expenses/{expense}/approve', [ExpenseController::class, 'approve'])->name('expenses.approve');
        Route::patch('expenses/{expense}/reject', [ExpenseController::class, 'reject'])->name('expenses.reject');
        Route::delete('expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');
        // The job's cost plan: a row with its vendor bill in one step, and the plan as a spreadsheet (rights checked in the controller).
        Route::post('jobs/{job}/cost-plan', [\App\Http\Controllers\CostPlanController::class, 'store'])->whereNumber('job')->name('cost-plan.store');
        Route::put('cost-plan/{expense}', [\App\Http\Controllers\CostPlanController::class, 'update'])->whereNumber('expense')->name('cost-plan.update');
        Route::get('jobs/{job}/cost-plan/export', [\App\Http\Controllers\CostPlanController::class, 'export'])->whereNumber('job')->name('cost-plan.export');
    });

    // -------------------------------------------------------------- cost sheets

    Route::middleware('can:cost_sheets.view')->group(function () {
        Route::get('cost-sheets', [CostSheetController::class, 'index'])->name('cost-sheets.index');
        Route::get('cost-sheets/profitability', [CostSheetController::class, 'profitability'])->name('cost-sheets.profitability');
        Route::get('cost-sheets/{costSheet}', [CostSheetController::class, 'show'])->name('cost-sheets.show');
        Route::post('jobs/{job}/cost-sheet', [CostSheetController::class, 'build'])->name('cost-sheets.build');
        Route::post('cost-sheets/{costSheet}/lines', [CostSheetController::class, 'addLine'])->name('cost-sheets.lines.store');
        Route::delete('cost-sheets/{costSheet}/lines/{line}', [CostSheetController::class, 'deleteLine'])->name('cost-sheets.lines.destroy');
        Route::patch('cost-sheets/{costSheet}/approve', [CostSheetController::class, 'approve'])->name('cost-sheets.approve');
        Route::post('cost-sheets/{costSheet}/revise', [CostSheetController::class, 'revise'])->name('cost-sheets.revise');
        Route::post('cost-sheets/{costSheet}/unlock', [CostSheetController::class, 'unlock'])->name('cost-sheets.unlock');
    });

    // -------------------------------------------------------------- billing

    Route::middleware('can:invoices.view')->group(function () {
        Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('invoices/ageing', [InvoiceController::class, 'ageing'])->name('invoices.ageing');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::get('invoices/{invoice}/print', [InvoiceController::class, 'print'])->name('invoices.print');
        Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
        Route::post('invoices/{invoice}/email', [InvoiceController::class, 'email'])->name('invoices.email');
        Route::get('jobs/{job}/invoices/create', [InvoiceController::class, 'createForJob'])->name('invoices.create');
        Route::post('jobs/{job}/invoices', [InvoiceController::class, 'storeForJob'])->name('invoices.store');
        Route::post('invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->name('invoices.issue');
        // A proforma: a draft one changed into the tax invoice; a charge added to it (Admin) so it gets billed.
        Route::post('invoices/{invoice}/to-tax', [\App\Http\Controllers\ProformaController::class, 'toTax'])->whereNumber('invoice')->name('invoices.to-tax');
        Route::post('invoices/{invoice}/make-tax', [\App\Http\Controllers\ProformaController::class, 'makeTax'])->whereNumber('invoice')->name('invoices.make-tax');
        Route::post('invoices/{invoice}/charges', [\App\Http\Controllers\ProformaController::class, 'addCharge'])->whereNumber('invoice')->name('invoices.add-charge');
        Route::post('invoices/{invoice}/lines', [\App\Http\Controllers\ProformaController::class, 'addLines'])->whereNumber('invoice')->name('invoices.add-lines');
        Route::delete('invoices/{invoice}/lines/{line}', [\App\Http\Controllers\ProformaController::class, 'removeLine'])->whereNumber(['invoice', 'line'])->name('invoices.remove-line');
        Route::post('invoices/{invoice}/irn', [InvoiceController::class, 'recordIrn'])->name('invoices.irn');
        Route::post('invoices/{invoice}/credit-note', [InvoiceController::class, 'creditNote'])->name('invoices.credit-note');
        Route::post('invoices/{invoice}/debit-note', [InvoiceController::class, 'debitNote'])->name('invoices.debit-note');
        Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');
        // Admin editing an issued invoice, only while it is safe (InvoiceAmendment); the old version is kept.
        Route::get('invoices/{invoice}/amend', [\App\Http\Controllers\InvoiceAmendController::class, 'edit'])->whereNumber('invoice')->name('invoices.amend');
        Route::put('invoices/{invoice}/amend', [\App\Http\Controllers\InvoiceAmendController::class, 'update'])->whereNumber('invoice')->name('invoices.amend.update');
        Route::delete('invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');
    });

    Route::middleware('can:receipts.view')->group(function () {
        Route::get('receipts', [ReceiptController::class, 'index'])->name('receipts.index');
        Route::get('receipts/create', [ReceiptController::class, 'create'])->name('receipts.create');
        Route::post('receipts', [ReceiptController::class, 'store'])->name('receipts.store');
        Route::get('receipts/{receipt}', [ReceiptController::class, 'show'])->name('receipts.show');
        Route::get('customers/{customer}/ledger', [ReceiptController::class, 'ledger'])->name('receipts.ledger');
    });

    // -------------------------------------------------------------- documents

    Route::middleware('can:documents.view')->group(function () {
        Route::get('jobs/{job}/documents', [DocumentSubmissionController::class, 'index'])->name('documents.index');
        Route::get('jobs/{job}/generate/{kind}', [GeneratedDocumentController::class, 'show'])->name('documents.generate');
        Route::get('jobs/{job}/generate/{kind}/pdf', [GeneratedDocumentController::class, 'pdf'])->name('documents.generate.pdf');
        Route::post('jobs/{job}/documents', [DocumentSubmissionController::class, 'store'])->name('documents.store');
        Route::patch('jobs/{job}/documents/{documentType}/received', [DocumentSubmissionController::class, 'markReceived'])
            ->name('documents.received');
        Route::delete('documents/{submission}', [DocumentSubmissionController::class, 'destroy'])->name('documents.destroy');
    });

    // -------------------------------------------------------------- reporting

    Route::middleware('can:reports.view')->prefix('reports')->name('reports.')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('transport-record', [ReportController::class, 'transportRecord'])->name('transport-record');
        Route::get('detention-register', [ReportController::class, 'detentionRegister'])->name('detention-register');
        Route::get('detention-recovery', [ReportController::class, 'detentionRecovery'])->name('detention-recovery');
        Route::get('cost-variance', [ReportController::class, 'costVariance'])->name('cost-variance');
        Route::get('performance', [ReportController::class, 'performance'])->name('performance');
        Route::get('dsr', [ReportController::class, 'dsr'])->name('dsr');
        Route::get('jobs-register', [ReportController::class, 'openJobs'])->name('jobs-register');
        Route::get('gst-register', [ReportController::class, 'gstRegister'])->name('gst-register');
        Route::get('gstr3b', [ReportController::class, 'gstr3b'])->name('gstr3b');
        Route::get('billing-register', [ReportController::class, 'billingRegister'])->name('billing-register');
        Route::get('tds-receivable', [ReportController::class, 'tdsReceivable'])->name('tds-receivable');
        Route::get('accounts-export', [ReportController::class, 'accountsExport'])->name('accounts-export');
        Route::get('milestone-tat', [ReportController::class, 'milestoneTat'])->name('milestone-tat');
        Route::get('transporter-payments', [ReportController::class, 'transporterPayments'])->name('transporter-payments');
    });

    // -------------------------------------------------------------- configuration

    // Each action below checks the specific master's own permission (masters_parties.create, masters_fleet.edit, ...);
    // there is no longer one blanket "masters" permission to gate the whole group with.
    Route::prefix('imports')->name('imports.')->group(function () {
        Route::get('/', [ImportController::class, 'index'])->name('index');
        Route::post('/', [ImportController::class, 'store'])->name('store');
        Route::get('template/{master}', [ImportController::class, 'template'])->name('template');
        Route::get('{batch}', [ImportController::class, 'show'])->name('show');
    });

    Route::get('masters', [MasterDataController::class, 'index'])->name('masters.index');
    Route::get('masters/{master}', [MasterDataController::class, 'list'])->name('masters.list');
    Route::get('masters/{master}/create', [MasterDataController::class, 'create'])->name('masters.create');
    Route::post('masters/{master}', [MasterDataController::class, 'store'])->name('masters.store');
    // The "+" beside the job form's customer, consignee, project and cargo pickers (JSON, no page reload).
    Route::post('masters/{master}/quick', [MasterDataController::class, 'quickStore'])->name('masters.quick-store');
    Route::get('masters/{master}/{id}/edit', [MasterDataController::class, 'edit'])->name('masters.edit');
    Route::put('masters/{master}/{id}', [MasterDataController::class, 'update'])->name('masters.update');
    Route::delete('masters/{master}/{id}', [MasterDataController::class, 'destroy'])->name('masters.destroy');

    // Official documents kept against a customer or vendor record itself (PAN, GST certificate, agreement, ...).
    // Only the masters that opted in (MasterRegistry: 'documents' => true) accept these; the controller checks.
    Route::post('masters/{master}/{id}/documents', [PartyDocumentController::class, 'store'])->name('party-documents.store');
    Route::get('masters/{master}/{id}/documents/{document}', [PartyDocumentController::class, 'download'])->whereNumber('document')->name('party-documents.download');
    Route::delete('masters/{master}/{id}/documents/{document}', [PartyDocumentController::class, 'destroy'])->whereNumber('document')->name('party-documents.destroy');

    // Finalising a Customer, Vendor, Consignee or Agent (masters_parties.approve, admin-only by default);
    // only the masters marked 'approvable' in MasterRegistry accept these.
    Route::post('masters/{master}/{id}/approve', [\App\Http\Controllers\PartyApprovalController::class, 'approve'])->whereNumber('id')->name('party-approval.approve');
    Route::post('masters/{master}/{id}/reject', [\App\Http\Controllers\PartyApprovalController::class, 'reject'])->whereNumber('id')->name('party-approval.reject');

    Route::middleware('can:trade_lanes.view')->group(function () {
        Route::get('trade-lanes', [TradeLaneController::class, 'index'])->name('trade-lanes.index');
        Route::get('trade-lanes/create', [TradeLaneController::class, 'create'])->name('trade-lanes.create');
        Route::post('trade-lanes', [TradeLaneController::class, 'store'])->name('trade-lanes.store');
        Route::get('trade-lanes/{tradeLane}/edit', [TradeLaneController::class, 'edit'])->name('trade-lanes.edit');
        Route::put('trade-lanes/{tradeLane}', [TradeLaneController::class, 'update'])->name('trade-lanes.update');
        Route::delete('trade-lanes/{tradeLane}', [TradeLaneController::class, 'destroy'])->name('trade-lanes.destroy');
    });

    Route::middleware('can:trade_lanes.view')->prefix('templates')->name('templates.')->group(function () {
        Route::get('/', [TemplateController::class, 'index'])->name('index');
        Route::get('milestones/create', [TemplateController::class, 'createMilestone'])->name('milestones.create');
        Route::post('milestones', [TemplateController::class, 'storeMilestone'])->name('milestones.store');
        Route::get('milestones/{template}/edit', [TemplateController::class, 'editMilestone'])->name('milestones.edit');
        Route::put('milestones/{template}', [TemplateController::class, 'updateMilestone'])->name('milestones.update');
        Route::delete('milestones/{template}', [TemplateController::class, 'destroyMilestone'])->name('milestones.destroy');
        Route::get('checklists/create', [TemplateController::class, 'createChecklist'])->name('checklists.create');
        Route::post('checklists', [TemplateController::class, 'storeChecklist'])->name('checklists.store');
        Route::get('checklists/{template}/edit', [TemplateController::class, 'editChecklist'])->name('checklists.edit');
        Route::put('checklists/{template}', [TemplateController::class, 'updateChecklist'])->name('checklists.update');
        Route::delete('checklists/{template}', [TemplateController::class, 'destroyChecklist'])->name('checklists.destroy');
    });

    Route::middleware('can:settings.view')->group(function () {
        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::get('notifications/test', [\App\Http\Controllers\MailTestController::class, 'show'])->name('notifications.test');
        Route::post('notifications/test', [\App\Http\Controllers\MailTestController::class, 'send'])->middleware('throttle:10,1')->name('notifications.test.send');
        Route::post('notifications/{log}/retry', [NotificationController::class, 'retry'])->name('notifications.retry');
        Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
    });

    // -------------------------------------------------------------- licences, cargo insurance

    Route::middleware('can:licences.view')->group(function () {
        Route::get('licences', [\App\Http\Controllers\LicenceController::class, 'index'])->name('licences.index');
        Route::get('licences/create', [\App\Http\Controllers\LicenceController::class, 'create'])->name('licences.create');
        Route::post('licences', [\App\Http\Controllers\LicenceController::class, 'store'])->name('licences.store');
        Route::get('licences/{licence}', [\App\Http\Controllers\LicenceController::class, 'show'])->whereNumber('licence')->name('licences.show');
        Route::get('licences/{licence}/edit', [\App\Http\Controllers\LicenceController::class, 'edit'])->whereNumber('licence')->name('licences.edit');
        Route::patch('licences/{licence}', [\App\Http\Controllers\LicenceController::class, 'update'])->whereNumber('licence')->name('licences.update');
        Route::delete('licences/{licence}', [\App\Http\Controllers\LicenceController::class, 'destroy'])->whereNumber('licence')->name('licences.destroy');
    });
    Route::post('jobs/{job}/licence', [\App\Http\Controllers\LicenceController::class, 'link'])->whereNumber('job')->middleware('can:licences.edit')->name('licences.link');

    Route::post('jobs/{job}/insurance', [\App\Http\Controllers\CargoInsuranceController::class, 'store'])->whereNumber('job')->middleware('can:jobs.edit')->name('insurance.store');
    Route::delete('jobs/{job}/insurance/{insurance}', [\App\Http\Controllers\CargoInsuranceController::class, 'destroy'])->whereNumber(['job', 'insurance'])->middleware('can:jobs.edit')->name('insurance.destroy');

    // -------------------------------------------------------------- duty estimate

    Route::post('jobs/{job}/duty-estimate', [\App\Http\Controllers\DutyEstimateController::class, 'store'])->whereNumber('job')->name('duty-estimate.store');
    Route::post('jobs/{job}/duty-estimate/apply', [\App\Http\Controllers\DutyEstimateController::class, 'apply'])->whereNumber('job')->name('duty-estimate.apply');

    // -------------------------------------------------------------- legs of a job

    Route::post('jobs/{job}/legs', [\App\Http\Controllers\JobLegController::class, 'store'])->whereNumber('job')->middleware('can:jobs.create')->name('legs.store');

    // -------------------------------------------------------------- container detention terms

    Route::patch('jobs/{job}/equipment-terms', [\App\Http\Controllers\EquipmentTermsController::class, 'update'])->whereNumber('job')->middleware('can:jobs.edit')->name('equipment-terms.update');

    // -------------------------------------------------------------- export stages

    Route::patch('jobs/{job}/export-stages', [\App\Http\Controllers\ExportStagesController::class, 'update'])->whereNumber('job')->middleware('can:jobs.edit')->name('export-stages.update');

    // -------------------------------------------------------------- sea carrier booking and house B/L number

    Route::patch('jobs/{job}/sea-booking', [\App\Http\Controllers\SeaBookingController::class, 'update'])->whereNumber('job')->middleware('can:jobs.edit')->name('sea-booking.update');
    Route::post('jobs/{job}/hbl-number', [\App\Http\Controllers\SeaBookingController::class, 'issueHbl'])->whereNumber('job')->middleware('can:jobs.edit')->name('sea-booking.hbl');

    // -------------------------------------------------------------- bill of lading release

    Route::post('jobs/{job}/bl/{step}', [\App\Http\Controllers\BlReleaseController::class, 'step'])->whereNumber('job')->whereIn('step', ['issue', 'release', 'surrender'])->middleware('can:jobs.edit')->name('bl.step');

    // -------------------------------------------------------------- master shipments

    Route::middleware('can:jobs.view')->group(function () {
        Route::get('master-shipments', [\App\Http\Controllers\MasterShipmentController::class, 'index'])->name('master-shipments.index');
        Route::get('master-shipments/create', [\App\Http\Controllers\MasterShipmentController::class, 'create'])->name('master-shipments.create');
        Route::post('master-shipments', [\App\Http\Controllers\MasterShipmentController::class, 'store'])->name('master-shipments.store');
        Route::get('master-shipments/{master}', [\App\Http\Controllers\MasterShipmentController::class, 'show'])->whereNumber('master')->name('master-shipments.show');
        Route::get('master-shipments/{master}/edit', [\App\Http\Controllers\MasterShipmentController::class, 'edit'])->whereNumber('master')->name('master-shipments.edit');
        Route::patch('master-shipments/{master}', [\App\Http\Controllers\MasterShipmentController::class, 'update'])->whereNumber('master')->name('master-shipments.update');
        Route::delete('master-shipments/{master}', [\App\Http\Controllers\MasterShipmentController::class, 'destroy'])->whereNumber('master')->name('master-shipments.destroy');
        Route::post('master-shipments/{master}/jobs', [\App\Http\Controllers\MasterShipmentController::class, 'attach'])->whereNumber('master')->name('master-shipments.attach');
        Route::delete('master-shipments/{master}/jobs/{job}', [\App\Http\Controllers\MasterShipmentController::class, 'detach'])->whereNumber(['master', 'job'])->name('master-shipments.detach');
    });

    // -------------------------------------------------------------- export realisation

    Route::middleware('can:export_realisation.view')->group(function () {
        Route::get('export-realisation', [\App\Http\Controllers\ExportRealisationController::class, 'index'])->name('export-realisation.index');
        Route::get('export-realisation/{realisation}', [\App\Http\Controllers\ExportRealisationController::class, 'show'])->whereNumber('realisation')->name('export-realisation.show');
        Route::post('jobs/{job}/realisation', [\App\Http\Controllers\ExportRealisationController::class, 'store'])->whereNumber('job')->name('export-realisation.store');
        Route::patch('export-realisation/{realisation}', [\App\Http\Controllers\ExportRealisationController::class, 'update'])->whereNumber('realisation')->name('export-realisation.update');
        Route::post('export-realisation/{realisation}/receipts', [\App\Http\Controllers\ExportRealisationController::class, 'receive'])->whereNumber('realisation')->name('export-realisation.receive');
        Route::delete('export-realisation/{realisation}/receipts/{receipt}', [\App\Http\Controllers\ExportRealisationController::class, 'destroyReceipt'])->whereNumber(['realisation', 'receipt'])->name('export-realisation.receipts.destroy');
    });

    // -------------------------------------------------------------- agent ledger

    Route::middleware('can:agent_ledger.view')->group(function () {
        Route::get('agent-ledger', [\App\Http\Controllers\AgentLedgerController::class, 'index'])->name('agent-ledger.index');
        Route::get('agent-ledger/{agent}', [\App\Http\Controllers\AgentLedgerController::class, 'show'])->whereNumber('agent')->name('agent-ledger.show');
        Route::post('agent-ledger/{agent}/entries', [\App\Http\Controllers\AgentLedgerController::class, 'store'])->whereNumber('agent')->name('agent-ledger.store');
        Route::post('agent-ledger/{agent}/entries/{entry}/reverse', [\App\Http\Controllers\AgentLedgerController::class, 'reverse'])->whereNumber(['agent', 'entry'])->name('agent-ledger.reverse');
        Route::post('agent-ledger/{agent}/profit-share', [\App\Http\Controllers\AgentLedgerController::class, 'profitShare'])->whereNumber('agent')->name('agent-ledger.profit-share');
    });

    // -------------------------------------------------------------- vendor bills

    Route::middleware('can:vendor_bills.view')->group(function () {
        Route::get('vendor-bills', [VendorBillController::class, 'index'])->name('vendor-bills.index');
        Route::get('vendor-bills/ageing', [VendorBillController::class, 'ageing'])->name('vendor-bills.ageing');
        Route::get('vendor-bills/create', [VendorBillController::class, 'create'])->name('vendor-bills.create');
        Route::post('vendor-bills', [VendorBillController::class, 'store'])->name('vendor-bills.store');
        Route::post('vendor-bills/pay', [VendorBillController::class, 'pay'])->name('vendor-bills.pay');
        Route::get('vendor-bills/{vendorBill}', [VendorBillController::class, 'show'])->name('vendor-bills.show');
        Route::get('vendor-bills/{vendorBill}/edit', [VendorBillController::class, 'edit'])->name('vendor-bills.edit');
        Route::put('vendor-bills/{vendorBill}', [VendorBillController::class, 'update'])->name('vendor-bills.update');
        Route::patch('vendor-bills/{vendorBill}/approve', [VendorBillController::class, 'approve'])->name('vendor-bills.approve');
        Route::patch('vendor-bills/{vendorBill}/tds', [VendorBillController::class, 'tds'])->name('vendor-bills.tds');
        Route::delete('vendor-bills/{vendorBill}', [VendorBillController::class, 'destroy'])->name('vendor-bills.destroy');
        // A truck's transporter advance or trip balance, paid from the payments list.
        Route::post('lr-dues/{lr}/pay', [\App\Http\Controllers\LrDuePaymentController::class, 'store'])->whereNumber('lr')->name('lr-dues.pay');
    });

    // Pay vendors: bills still to pay across jobs, to approve and pay.
    Route::get('vendor-payments', [VendorBillController::class, 'payments'])->middleware(['can:vendor_bills.view', 'can:vendor_payments.view'])->name('vendor-payments.index');
    // Payments by job: open vendor bills and LR advances / balances, grouped under their job.
    Route::get('payments-by-job', [VendorBillController::class, 'byJob'])->middleware('can:vendor_payments.view')->name('payables.by-job');

    // -------------------------------------------------------------- parking

    Route::middleware('can:parking.view')->group(function () {
        Route::get('parking', [ParkingController::class, 'index'])->name('parking.index');
        Route::post('vehicles/{vehicle}/parking', [ParkingController::class, 'store'])->name('parking.store');
        Route::put('parking/{parking}', [ParkingController::class, 'update'])->name('parking.update');
        Route::delete('parking/{parking}', [ParkingController::class, 'destroy'])->name('parking.destroy');
        Route::get('parking/suggest-rate', [ParkingController::class, 'suggestRate'])->name('parking.suggest-rate');
    });

    // -------------------------------------------------------------- compliance

    Route::middleware('can:compliance.view')->group(function () {
        Route::get('compliance', [ComplianceController::class, 'index'])->name('compliance.index');
        Route::get('jobs/{job}/compliance', [ComplianceController::class, 'screen'])->name('compliance.screen');
        Route::post('compliance/{exception}/override', [ComplianceController::class, 'override'])->name('compliance.override');
        Route::post('jobs/{job}/compliance/sign-off', [ComplianceController::class, 'signOff'])->name('compliance.sign-off');
    });

    // -------------------------------------------------------------- document files

    Route::middleware('can:documents.view')->group(function () {
        Route::get('documents/expiring', [DocumentController::class, 'expiring'])->name('documents.expiring');
        Route::post('jobs/{job}/documents/upload', [DocumentController::class, 'store'])->name('documents.upload');
        Route::get('jobs/{job}/documents/download-all', [DocumentController::class, 'downloadAll'])->name('documents.download-all');
        Route::get('documents/{document}/download', [DocumentController::class, 'download'])->name('documents.download');
        Route::delete('documents/file/{document}', [DocumentController::class, 'destroy'])->name('documents.file.destroy');
    });
    // -------------------------------------------------------------- administration

    Route::middleware('can:users.view')->group(function () {
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::get('users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::post('users/deletion-requests/{deletionRequest}/complete', [\App\Http\Controllers\AccountDeletionController::class, 'complete'])->middleware('can:users.edit')->name('users.deletion.complete');
        Route::delete('users/{user}/devices/{device}', [UserController::class, 'revokeDevice'])->middleware('can:users.edit')->name('users.devices.destroy');
        Route::patch('users/{user}/unlock', [UserController::class, 'unlock'])->name('users.unlock');
        Route::patch('users/{user}/two-factor-reset', [UserController::class, 'resetTwoFactor'])->name('users.two-factor-reset');
        Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    });

    Route::middleware('can:roles.view')->group(function () {
        Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
        Route::get('roles/create', [RoleController::class, 'create'])->name('roles.create');
        Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
        Route::get('roles/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit');
        Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
    });

    // Staff side of the customer portal: sign-ups to approve, queries, documents sent in, invoice disputes.
    Route::middleware('can:customer_portal.view')->prefix('customer-portal')->name('customer-portal.')->group(function () {
        $c = \App\Http\Controllers\CustomerPortalAdminController::class;
        Route::get('signups', [$c, 'signups'])->name('signups');
        Route::get('signups/{signup}', [$c, 'signup'])->whereNumber('signup')->name('signups.show');
        Route::post('signups/{signup}/approve', [$c, 'approve'])->whereNumber('signup')->name('signups.approve');
        Route::post('signups/{signup}/reject', [$c, 'reject'])->whereNumber('signup')->name('signups.reject');
        Route::get('signups/{signup}/kyc/{file}', [$c, 'kyc'])->whereNumber('signup')->name('signups.kyc');
        Route::get('queries', [$c, 'queries'])->name('queries');
        Route::get('queries/{query}', [$c, 'showQuery'])->whereNumber('query')->name('queries.show');
        Route::post('queries/{query}/reply', [$c, 'reply'])->whereNumber('query')->name('queries.reply');
        Route::post('queries/{query}/close', [$c, 'close'])->whereNumber('query')->name('queries.close');
        Route::get('query-messages/{message}/attachment', [$c, 'queryAttachment'])->whereNumber('message')->name('queries.attachment');
        Route::get('uploads', [$c, 'uploads'])->name('uploads');
        Route::get('uploads/{upload}/file', [$c, 'uploadFile'])->whereNumber('upload')->name('uploads.file');
        Route::post('uploads/{upload}/accept', [$c, 'accept'])->whereNumber('upload')->name('uploads.accept');
        Route::post('uploads/{upload}/reject', [$c, 'rejectUpload'])->whereNumber('upload')->name('uploads.reject');
        Route::get('disputes', [$c, 'disputes'])->name('disputes');
        Route::post('disputes/{invoice}/resolve', [$c, 'resolveDispute'])->whereNumber('invoice')->name('disputes.resolve');

        // Logins and invitations, documents asked of a customer, payments customers report.
        $a = \App\Http\Controllers\CustomerPortalAccountsController::class;
        Route::get('logins', [$a, 'logins'])->name('logins');
        Route::post('logins/invite', [$a, 'invite'])->middleware('throttle:20,1')->name('logins.invite');
        Route::post('logins/{user}/resend', [$a, 'resendInvite'])->whereNumber('user')->middleware('throttle:20,1')->name('logins.resend');
        Route::post('jobs/{job}/document-requests', [$a, 'requestDocument'])->whereNumber('job')->name('document-requests.store');
        Route::post('document-requests/{documentRequest}/cancel', [$a, 'cancelRequest'])->whereNumber('documentRequest')->name('document-requests.cancel');
        Route::get('payments', [$a, 'payments'])->name('payments');
        Route::get('payments/{advice}/file', [$a, 'paymentFile'])->whereNumber('advice')->name('payments.file');
        Route::post('payments/{advice}/reject', [$a, 'rejectPayment'])->whereNumber('advice')->name('payments.reject');
    });

    Route::middleware('can:audit.view')->group(function () {
        Route::get('audit', [AuditController::class, 'index'])->name('audit.index');
        Route::get('audit/logins', [AuditController::class, 'logins'])->name('audit.logins');
    });

    Route::middleware('can:backups.view')->group(function () {
        Route::get('backups', [BackupController::class, 'index'])->name('backups.index');
        Route::post('backups', [BackupController::class, 'store'])->name('backups.store');
        Route::get('backups/{run}/download', [BackupController::class, 'download'])->name('backups.download');
        Route::post('backups/{run}/verify', [BackupController::class, 'verify'])->name('backups.verify');
        Route::delete('backups/{run}', [BackupController::class, 'destroy'])->name('backups.destroy');
    });
});
