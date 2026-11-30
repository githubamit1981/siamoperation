<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Writes an audit line for every file a portal user downloads (invoice, LR, quotation, document, Excel export, ZIP), so
 * "who took which document, and when" can be answered from the audit log like any other change.
 */
class LogPortalDownloads
{
    /** Route parameter => the record it names. Anything else (a report export) is logged against the customer. */
    private const RECORDS = [
        'invoice' => \App\Models\Invoice::class,
        'lr' => \App\Models\LrRegister::class,
        'document' => \App\Models\Document::class,
        'upload' => \App\Models\CustomerUpload::class,
        'message' => \App\Models\PortalQueryMessage::class,
        'quotation' => \App\Models\Quotation::class,
        'advice' => \App\Models\PaymentAdvice::class,
        'job' => \App\Models\Job::class,
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $user = $request->user();
        $disposition = (string) $response->headers->get('Content-Disposition');

        if (! $user || ! $user->isPortalUser() || ! $response->isSuccessful() || ! str_contains($disposition, 'attachment')) {
            return $response;
        }

        [$type, $id] = [\App\Models\Customer::class, $user->customer_id ?? $user->vendor_id];
        foreach (self::RECORDS as $parameter => $class) {
            if ($request->route($parameter) !== null) {
                [$type, $id] = [$class, (int) $request->route($parameter)];
                break;
            }
        }

        preg_match('/filename\*?=(?:UTF-8\'\')?"?([^";]+)"?/i', $disposition, $m);

        try {
            ActivityLog::create([
                'user_id' => $user->id,
                'event' => 'downloaded',
                'auditable_type' => $type,
                'auditable_id' => (int) $id,
                'description' => mb_substr('Downloaded ' . rawurldecode($m[1] ?? 'a file') . ' from the portal', 0, 191),
                'new_values' => ['route' => $request->route()?->getName(), 'export' => $request->query('export')],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 500) ?: null,
            ]);
        } catch (\Throwable $e) {
            // The download itself must never fail because the log could not be written.
            report($e);
        }

        return $response;
    }
}
