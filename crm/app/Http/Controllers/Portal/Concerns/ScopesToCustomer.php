<?php

namespace App\Http\Controllers\Portal\Concerns;

use App\Models\Invoice;
use App\Models\Job;
use App\Models\Role;
use Illuminate\Http\Request;

/**
 * Every customer-portal query starts here: from the signed-in account's own customer. A record belonging to anyone else
 * is simply "not found", whatever id is typed into the address bar.
 */
trait ScopesToCustomer
{
    protected function customerId(Request $request): int
    {
        $id = $request->user()->customer_id;

        abort_if($id === null || $request->user()->role?->slug !== Role::CUSTOMER, 403, 'This login is not linked to a customer.');

        return (int) $id;
    }

    /** Jobs booked for, or billed to, this customer. */
    protected function jobs(int $customerId)
    {
        return Job::query()->where(fn ($q) => $q->where('customer_id', $customerId)->orWhere('billing_to_customer_id', $customerId));
    }

    /** Issued documents only: a draft or proforma is not yet the customer's business. */
    protected function invoices(int $customerId)
    {
        return Invoice::query()
            ->where('customer_id', $customerId)
            ->where('type', '!=', 'proforma')
            ->whereIn('status', ['issued', 'part_paid', 'paid']);
    }

    /** One of this customer's jobs, or a 404. */
    protected function ownJob(Request $request, int $jobId): Job
    {
        return $this->jobs($this->customerId($request))->findOrFail($jobId);
    }

    /** Streams rows as an Excel workbook. */
    protected function xlsx(string $filename, array $headers, iterable $rows): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $writer = new \OpenSpout\Writer\XLSX\Writer();
            $writer->openToFile('php://output');
            $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues($headers));

            foreach ($rows as $row) {
                $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues(array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('d/m/Y') : $v, $row)));
            }

            $writer->close();
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
