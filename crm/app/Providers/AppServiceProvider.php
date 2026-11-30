<?php

namespace App\Providers;

use App\Models\Role;
use App\Support\PermissionRegistry;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(\App\Services\Backup\BackupDriver::class, \App\Services\Backup\MysqlBackupDriver::class);
    }

    public function boot(): void
    {
        // MariaDB 10.4 indexes cap out below the utf8mb4 default length.
        Schema::defaultStringLength(191);

        // Every ->links() uses the theme's own pager, not Laravel's Tailwind default.
        Paginator::defaultView('vendor.pagination.siam');

        $this->registerGates();
        $this->registerViewComposers();
        $this->registerBladeDirectives();
        $this->registerMailEvents();
    }

    /**
     * What happens to a job, and the records around it, can send an email (see JobMailer). Hooked on the models so every
     * way of making the change is covered, whether a screen, an import or a scheduled run.
     *
     * Every listener here returns nothing on purpose. Laravel stops handing an event to the listeners after one that
     * returns false, and the audit trail is one of them; an arrow function ending in `&&` would return false whenever there
     * was nothing to send, and quietly switch the audit trail off for these models.
     */
    private function registerMailEvents(): void
    {
        $mailer = fn () => app(\App\Services\Mail\JobMailer::class);
        $changed = fn ($model, string $field) => $model->wasChanged($field) || $model->wasRecentlyCreated;

        \App\Models\Job::updated(function ($job) use ($mailer) {
            if ($job->wasChanged('status')) {
                $mailer()->jobStatusChanged($job, $job->getOriginal('status'));

                // Delivered: are the originals already in? Done after any surrounding transaction, so the status
                // history a screen writes for the change itself comes first.
                if ($job->status === 'delivered') {
                    \Illuminate\Support\Facades\DB::afterCommit(fn () => app(\App\Services\Jobs\BillingReadiness::class)->sync($job->id));
                }
            }
        });

        // A document received, sent or uploaded (or taken away) can be the one that makes a delivered job billable.
        $documentChanged = function ($document) {
            if ($document->job_id ?? null) {
                \Illuminate\Support\Facades\DB::afterCommit(fn () => app(\App\Services\Jobs\BillingReadiness::class)->sync($document->job_id));
            } elseif (($document->documentable_type ?? null) === \App\Models\Job::class) {
                \Illuminate\Support\Facades\DB::afterCommit(fn () => app(\App\Services\Jobs\BillingReadiness::class)->sync($document->documentable_id));
            }
        };
        \App\Models\DocumentSubmission::saved(function ($document) use ($documentChanged) {
            $documentChanged($document);
        });
        \App\Models\DocumentSubmission::deleted(function ($document) use ($documentChanged) {
            $documentChanged($document);
        });
        \App\Models\Document::saved(function ($document) use ($documentChanged) {
            $documentChanged($document);
        });

        \App\Models\JobMilestone::saved(function ($milestone) use ($mailer, $changed) {
            if ($milestone->is_completed && $changed($milestone, 'is_completed')) {
                $mailer()->milestoneCompleted($milestone);
            }
        });

        \App\Models\ExpenseEntry::saved(function ($expense) use ($mailer, $changed) {
            if ($changed($expense, 'status')) {
                $mailer()->expenseChanged($expense);
            }
        });

        \App\Models\VendorBill::saved(function ($bill) use ($mailer, $changed) {
            if ($bill->status === 'submitted' && $changed($bill, 'status')) {
                $mailer()->vendorBillSubmitted($bill);
            }
        });

        \App\Models\ComplianceException::created(function ($finding) use ($mailer) {
            $mailer()->complianceRaised($finding);
        });

        \App\Models\Quotation::updated(function ($quotation) use ($mailer) {
            if ($quotation->wasChanged('status')) {
                $mailer()->quotationDecided($quotation);
            }
        });

        // ---- customer portal: emails to the customer's own logins (each template off until Admin turns it on)
        $portal = fn () => app(\App\Services\Mail\PortalMailer::class);

        \App\Models\Job::created(function ($job) use ($portal) {
            \Illuminate\Support\Facades\DB::afterCommit(fn () => $portal()->shipmentBooked($job->fresh()));
        });

        \App\Models\JobVehicle::saved(function ($unit) use ($portal) {
            if ($unit->pod_received_at && $unit->wasChanged('pod_received_at') && ! $unit->getOriginal('pod_received_at')) {
                $portal()->unitDelivered($unit);
            }
        });

        \App\Models\Invoice::saved(function ($invoice) use ($portal, $changed) {
            if ($invoice->status === 'issued' && $invoice->type !== 'proforma' && $changed($invoice, 'status')) {
                \Illuminate\Support\Facades\DB::afterCommit(fn () => $portal()->invoiceIssued($invoice->fresh()));
            }
        });

        \App\Models\Quotation::saved(function ($quotation) use ($portal, $changed) {
            if ($quotation->status === 'sent' && $quotation->direction === 'sale' && $changed($quotation, 'status')) {
                $portal()->quotationWaiting($quotation);
            }
        });

        \App\Models\CustomerDocumentRequest::created(function ($request) use ($portal) {
            $portal()->documentRequested($request);
        });

        // A customer's password changed anywhere (profile, reset link, an administrator): tell them.
        \App\Models\User::updated(function ($user) use ($portal) {
            if ($user->wasChanged('password') && $user->customer_id && $user->role?->slug === \App\Models\Role::CUSTOMER) {
                $portal()->passwordChanged($user);
            }
        });
    }

    /** One gate per permission, so routes and views share the same check. */
    protected function registerGates(): void
    {
        foreach (PermissionRegistry::all() as $permission) {
            Gate::define($permission['name'], fn ($user) => $user->hasPermission($permission['name']));
        }

        Gate::before(fn ($user) => $user->role?->slug === Role::ADMIN ? true : null);
    }

    protected function registerViewComposers(): void
    {
        View::composer('partials.sidebar', function ($view) {
            $user = auth()->user();

            $view->with('openJobCount', $user
                ? \App\Models\Job::query()->visibleTo($user)->open()->count()
                : null);
        });
    }

    protected function registerBladeDirectives(): void
    {
        // @money(1234.5) -> 1,234.50 in Indian digit grouping
        // Tax identifiers are checked by their structure, so a typo is caught where it is typed.
        \Illuminate\Support\Facades\Validator::extend('gstin', fn ($attribute, $value) => $value === null || $value === '' || \App\Support\TaxIds::isGstin($value), 'The :attribute is not a valid GSTIN. Check the 15 characters against the registration certificate.');
        \Illuminate\Support\Facades\Validator::extend('udyam', fn ($attribute, $value) => $value === null || $value === '' || \App\Support\TaxIds::isUdyam($value), 'The :attribute is not a valid Udyam number. It reads like UDYAM-WB-10-0039729.');
        \Illuminate\Support\Facades\Validator::extend('pan', fn ($attribute, $value) => $value === null || $value === '' || \App\Support\TaxIds::isPan($value), 'The :attribute is not a valid PAN (five letters, four digits, one letter).');

        Blade::directive('money', function ($expression) {
            return "<?php echo \App\Support\Format::money($expression); ?>";
        });

        Blade::directive('shortdate', function ($expression) {
            return "<?php echo \App\Support\Format::date($expression); ?>";
        });
    }
}
