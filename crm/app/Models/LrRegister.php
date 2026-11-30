<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LrRegister extends Model
{
    use HasFactory, RecordsActivity;

    protected $table = 'lr_register';

    protected $fillable = [
        'lr_no', 'serial_no', 'billing_entity_id', 'issued_to_user_id', 'issued_on',
        'job_vehicle_id', 'job_id', 'used_on', 'lr_date', 'status', 'remarks',
        'consignor_name', 'consignor_address', 'consignor_gstin',
        'consignee_name', 'consignee_address', 'consignee_gstin',
        'delivery_at_name', 'delivery_at_address', 'delivery_at_state',
        'from_place', 'to_place', 'vehicle_no', 'eway_bill_no', 'eway_bill_date', 'eway_bill_valid_until',
        'packages_count', 'goods_description', 'actual_weight', 'charged_weight',
        'weight_unit', 'weight_is_fixed', 'order_no', 'order_date',
        'risk_type', 'insurance_note', 'demurrage_after_days', 'demurrage_rate_per_qtl',
        'freight', 'hamali_charge', 'surcharge', 'statistical_charge',
        'risk_charge', 'gst_charge', 'total_charge', 'freight_terms',
        'declared_value', 'declared_value_currency',
        // Customer references for the consignment
        'lr_type', 'bid_lot', 'trip_no', 'so_sto_no', 'billing_document_no', 'delivery_number', 'shipment_no',
        'customer_invoice_no', 'customer_invoice_date', 'indent_date', 'indented_vehicle_type_id', 'drop_point', 'contact_details',
        // Transporter money for the trip
        'transporter_id', 'tds_declaration_received', 'trip_freight', 'advance_percent', 'advance_paid', 'advance_paid_on',
        'debit_amount', 'debit_remarks', 'balance_paid_on', 'vendor_bill_no', 'vendor_bill_date', 'bid_rate_per_mt',
        // Cargo, route and customs for the truck (road jobs keep these on the LR, not the job)
        'cargo_id', 'volume', 'transhipment_place', 'export_date', 'sb_no', 'sb_date', 'be_no', 'be_date', 'leo_date', 'leo_time',
        'incoterm_id', 'is_dangerous', 'imo_class', 'un_number', 'is_reefer', 'reefer_temp_c',
        'fumigation_required', 'phyto_required', 'coo_required', 'has_transhipment',
    ];

    /** Yes/no fields posted as checkboxes: an unticked box is simply absent from the form. */
    public const FLAGS = ['is_dangerous', 'is_reefer', 'fumigation_required', 'phyto_required', 'coo_required', 'has_transhipment'];

    public const LR_TYPES = ['C1' => 'C1', 'C2' => 'C2'];

    public const DROP_POINTS = ['1st point' => '1st point', '2nd point' => '2nd point', '3rd point' => '3rd point'];

    /**
     * The drop points offered on the LR: the list in Settings (one per line), which the "+" beside the picker adds to,
     * starting from the three above. A value already saved on an LR is kept even if it later leaves the list.
     *
     * @return array<string, string>
     */
    public static function dropPoints(): array
    {
        $list = collect(preg_split('/\R/', (string) Setting::get('lr.drop_points', implode('
', self::DROP_POINTS))))
            ->map(fn ($p) => trim($p))->filter()->unique()->values();

        return $list->combine($list)->all();
    }

    /** LR numbers: the year and a 7-digit running number, e.g. 26270000001. */
    public const NUMBER_FORMAT = '{FYC}{SEQ}';

    public const NUMBER_PADDING = 7;

    protected function casts(): array
    {
        return [
            'issued_on' => 'date',
            'used_on' => 'date',
            'lr_date' => 'date',
            'order_date' => 'date',
            'eway_bill_date' => 'date',
            'eway_bill_valid_until' => 'date',
            'actual_weight' => 'decimal:3',
            'charged_weight' => 'decimal:3',
            'weight_is_fixed' => 'boolean',
            'demurrage_rate_per_qtl' => 'decimal:2',
            'freight' => 'decimal:2',
            'hamali_charge' => 'decimal:2',
            'surcharge' => 'decimal:2',
            'statistical_charge' => 'decimal:2',
            'risk_charge' => 'decimal:2',
            'gst_charge' => 'decimal:2',
            'total_charge' => 'decimal:2',
            'declared_value' => 'decimal:2',
            'customer_invoice_date' => 'date',
            'indent_date' => 'date',
            'tds_declaration_received' => 'boolean',
            'trip_freight' => 'decimal:2',
            'advance_percent' => 'decimal:2',
            'tds_percent' => 'decimal:3',
            'tds_amount' => 'decimal:2',
            'advance_payable' => 'decimal:2',
            'advance_paid' => 'decimal:2',
            'advance_paid_on' => 'date',
            'debit_amount' => 'decimal:2',
            'balance_payable' => 'decimal:2',
            'balance_paid_on' => 'date',
            'vendor_bill_date' => 'date',
            'bid_rate_per_mt' => 'decimal:2',
            'booking_rate_per_mt' => 'decimal:2',
            'bid_difference_per_mt' => 'decimal:2',
            'bid_gain_loss' => 'decimal:2',
            'volume' => 'decimal:4',
            'export_date' => 'date',
            'sb_date' => 'date',
            'be_date' => 'date',
            'leo_date' => 'date',
            'is_dangerous' => 'boolean',
            'is_reefer' => 'boolean',
            'reefer_temp_c' => 'decimal:1',
            'fumigation_required' => 'boolean',
            'phyto_required' => 'boolean',
            'coo_required' => 'boolean',
            'has_transhipment' => 'boolean',
        ];
    }

    /**
     * The next LR number in the series of the financial year the LR date falls in.
     * Always issued by the system, never typed, so it is unique by construction; the
     * existence check only guards against a number someone entered before this rule.
     */
    public static function nextNumber(\DateTimeInterface|string|null $lrDate = null): string
    {
        $fy = self::financialYearFor($lrDate);

        do {
            $number = NumberSequence::nextFor('lr', null, $fy?->id, null, [
                'padding' => self::NUMBER_PADDING,
                'format' => self::NUMBER_FORMAT,
            ]);
        } while (static::where('lr_no', $number)->exists());

        return $number;
    }

    /**
     * The number the next LR dated $lrDate will get, shown on the new-LR form. Nothing is
     * reserved: if someone else saves an LR first, this one takes the number after.
     */
    public static function previewNumber(\DateTimeInterface|string|null $lrDate = null): string
    {
        $fy = self::financialYearFor($lrDate);

        $sequence = NumberSequence::where('document_type', 'lr')->whereNull('billing_entity_id')
            ->where('financial_year_id', $fy?->id)->whereNull('operation_type')->first()
            ?? new NumberSequence(['padding' => self::NUMBER_PADDING, 'format' => self::NUMBER_FORMAT, 'next_number' => 1]);
        $sequence->setRelation('financialYear', $fy);

        $next = (int) $sequence->next_number;
        while (static::where('lr_no', $number = $sequence->render($next))->exists()) {
            $next++;
        }

        return $number;
    }

    private static function financialYearFor(\DateTimeInterface|string|null $lrDate): ?FinancialYear
    {
        $date = \Illuminate\Support\Carbon::parse($lrDate ?? now())->toDateString();

        return FinancialYear::whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)->first()
            ?? FinancialYear::where('is_current', true)->first();
    }

    /** The four copies the printed set is issued in. */
    public const COPIES = [
        'consignor' => 'Consignor / Consignee Copy',
        'consignee' => 'Consignee Copy',
        'driver' => 'Driver Copy',
        'office' => 'Office Copy',
    ];

    public function billingEntity(): BelongsTo
    {
        return $this->belongsTo(BillingEntity::class);
    }

    public function issuedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_to_user_id');
    }

    public function jobVehicle(): BelongsTo
    {
        return $this->belongsTo(JobVehicle::class);
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    /** The job expense that carries this truck's trip freight (see TransportCost). */
    public function freightExpense(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ExpenseEntry::class, 'lr_register_id')->where('lr_charge', 'trip_freight');
    }

    /** The job expenses that carry this LR's charges paid to the transporter: hamali, surcharge, risk, statistical. */
    public function chargeExpenses(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ExpenseEntry::class, 'lr_register_id')->where('lr_charge', '!=', 'trip_freight');
    }

    /** The LR's charges paid to the transporter, booked as the truck's expenses beside the trip freight. */
    public function transporterCharges(): float
    {
        return round(collect(array_keys(\App\Services\Jobs\TransportCost::LR_CHARGES))->sum(fn ($column) => (float) $this->{$column}), 2);
    }

    public function transporter(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'transporter_id');
    }

    public function cargo(): BelongsTo
    {
        return $this->belongsTo(Cargo::class);
    }

    public function incoterm(): BelongsTo
    {
        return $this->belongsTo(Incoterm::class);
    }

    public function indentedVehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class, 'indented_vehicle_type_id');
    }

    /** The truck placed was not the type the customer indented for. */
    public function vehicleTypeMismatch(): ?string
    {
        $placed = $this->jobVehicle?->vehicleType;

        if (! $this->indented_vehicle_type_id || ! $placed || $placed->id === $this->indented_vehicle_type_id) {
            return null;
        }

        return "Indent asked for {$this->indentedVehicleType?->name}, but {$placed->name} was placed.";
    }

    /** Loaded quantity in metric tonnes, which is what freight and bid rates are struck in. */
    public function quantityMt(): ?float
    {
        $weight = (float) ($this->actual_weight ?: $this->charged_weight);

        if ($weight <= 0) {
            return null;
        }

        return strtoupper((string) $this->weight_unit) === 'MTS' ? $weight : $weight / 1000;
    }

    /** The transporter's PAN: the vendor record first, else the owner PAN on the truck. */
    public function transporterPan(): ?string
    {
        $pan = $this->transporter?->pan ?: $this->jobVehicle?->owner_pan;

        return filled($pan) ? strtoupper(trim($pan)) : null;
    }

    /**
     * TDS on the transporter's freight (section 194C): nothing once the transporter has given
     * the declaration under 194C(6); otherwise the rate set on the vendor, else 1% for an
     * individual or HUF (4th letter of the PAN is P or H) and 2% for anyone else, and 20%
     * when there is no PAN at all (section 206AA).
     */
    public function tdsRate(): float
    {
        if ($this->tds_declaration_received) {
            return 0.0;
        }

        if ((float) $this->transporter?->tds_percent > 0) {
            return (float) $this->transporter->tds_percent;
        }

        $pan = $this->transporterPan();

        if (! $pan || strlen($pan) < 4) {
            return 20.0;
        }

        return in_array($pan[3], ['P', 'H'], true) ? 1.0 : 2.0;
    }

    /**
     * Everything the sheet worked out by hand for the transporter and the bid: TDS, advance
     * payable, balance payable, booking rate per MT, and the gain or loss against the bid rate.
     */
    public function recalculateTripMoney(): void
    {
        // The transporter or truck may just have been changed on the form.
        $this->unsetRelation('transporter')->unsetRelation('jobVehicle');

        $freight = $this->trip_freight !== null ? (float) $this->trip_freight : null;
        $qty = $this->quantityMt();

        if ($freight === null) {
            $this->tds_percent = $this->tds_amount = $this->advance_payable = $this->balance_payable = null;
            $this->booking_rate_per_mt = $this->bid_difference_per_mt = $this->bid_gain_loss = null;

            return;
        }

        $this->tds_percent = $this->tdsRate();
        $tds = round($freight * $this->tds_percent / 100); // TDS is rounded to the rupee
        $this->tds_amount = $tds;

        $this->advance_payable = $this->advance_percent !== null
            ? round($freight * (float) $this->advance_percent / 100 - $tds, 2)
            : null;

        $this->balance_payable = round($freight - (float) $this->advance_paid - (float) $this->debit_amount - $tds, 2);

        $this->booking_rate_per_mt = $qty ? round($freight / $qty, 2) : null;

        if ($qty && $this->bid_rate_per_mt !== null) {
            $this->bid_difference_per_mt = round((float) $this->bid_rate_per_mt - (float) $this->booking_rate_per_mt, 2);
            $this->bid_gain_loss = round($this->bid_difference_per_mt * $qty, 2);
        } else {
            $this->bid_difference_per_mt = $this->bid_gain_loss = null;
        }
    }

    /** What the printed LR (and its PDF) needs: the same document for staff and for the customer portal. */
    public function printData(string $copy = 'consignor'): array
    {
        $this->loadMissing('billingEntity');

        $path = public_path('images/logo.png');

        return [
            'lr' => $this,
            'copyLabel' => strtoupper(self::COPIES[$copy] ?? self::COPIES['consignor']),
            // dompdf cannot fetch over HTTP, so the logo is embedded inline.
            'logo' => is_file($path) ? 'data:image/png;base64,' . base64_encode(file_get_contents($path)) : null,
        ];
    }

    public function auditDescription(): ?string
    {
        return $this->lr_no;
    }

    /** True once the consignment note itself has been filled in. */
    public function isIssuedAsDocument(): bool
    {
        return filled($this->consignor_name) && filled($this->vehicle_no);
    }

    /** The charge block totals to this; it is never typed by hand. */
    public function recalculateTotal(): void
    {
        $this->total_charge = round(
            (float) $this->freight
            + (float) $this->hamali_charge
            + (float) $this->surcharge
            + (float) $this->statistical_charge
            + (float) $this->risk_charge
            + (float) $this->gst_charge,
            2
        );
    }

    /** Weight in quintals, which is the unit the demurrage clause is struck in. */
    public function chargedWeightQuintals(): ?float
    {
        $weight = (float) ($this->charged_weight ?: $this->actual_weight);

        if ($weight <= 0) {
            return null;
        }

        $kgs = strtoupper($this->weight_unit) === 'MTS' ? $weight * 1000 : $weight;

        return round($kgs / 100, 3);
    }
}
