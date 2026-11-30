<?php

namespace Tests\Feature;

use App\Models\BillingEntity;
use App\Models\CostSheet;
use App\Models\ExpenseEntry;
use App\Models\Job;
use App\Models\JobMilestone;
use App\Models\JobVehicle;
use App\Models\LrRegister;
use App\Models\User;
use App\Services\Billing\BillingGate;
use App\Services\Billing\InvoiceBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A job is the spine of the system, so what hangs off it has to stay wired:
 * the LR register is the single source for LR numbers, and a job with money
 * attached cannot be deleted.
 */
class JobConnectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function admin(): User
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    private function vehiclePayload(JobVehicle $vehicle, array $overrides = []): array
    {
        return array_merge([
            'vehicle_no' => $vehicle->vehicle_no,
            'weight_type' => 'MTS',
            'status' => 'planned',
        ], $overrides);
    }

    private function lrDocument(JobVehicle $vehicle): array
    {
        return [
            'billing_entity_id' => BillingEntity::value('id'),
            'lr_date' => '2026-09-19',
            'job_vehicle_id' => $vehicle->id,
            'consignor_name' => 'Test Consignor',
            'consignee_name' => 'Test Consignee',
            'from_place' => 'KOLKATA',
            'to_place' => 'BENAPOLE',
            'vehicle_no' => $vehicle->vehicle_no,
            'weight_unit' => 'MTS',
            'risk_type' => 'owner',
            'freight_terms' => 'to_pay',
        ];
    }

    // -------------------------------------------------------------- LR <-> vehicle

    public function test_every_demo_vehicle_lr_number_has_a_register_row_on_that_truck(): void
    {
        foreach (JobVehicle::whereNotNull('lr_no')->get() as $vehicle) {
            $this->assertTrue(
                LrRegister::where('lr_no', $vehicle->lr_no)
                    ->where('job_vehicle_id', $vehicle->id)
                    ->where('job_id', $vehicle->job_id)
                    ->exists(),
                "Vehicle {$vehicle->vehicle_no} carries LR {$vehicle->lr_no} with no register row behind it."
            );
        }
    }

    public function test_the_vehicle_form_can_neither_type_nor_clear_an_lr_number(): void
    {
        $vehicle = JobVehicle::whereNotNull('lr_no')->firstOrFail();
        $lrNo = $vehicle->lr_no;

        foreach (['NOSUCH9', ''] as $typed) {
            $this->actingAs($this->admin())
                ->put("/vehicles/{$vehicle->id}", $this->vehiclePayload($vehicle, ['lr_no' => $typed, 'lr_date' => '2020-01-01']))
                ->assertSessionHasNoErrors();

            $this->assertSame($lrNo, $vehicle->fresh()->lr_no);
            $this->assertSame($vehicle->id, LrRegister::where('lr_no', $lrNo)->value('job_vehicle_id'));
        }
    }

    public function test_creating_an_lr_stamps_its_automatic_number_on_the_truck_and_job(): void
    {
        $vehicle = JobVehicle::firstOrFail();
        $previous = $vehicle->lr_no;

        $this->actingAs($this->admin())->post('/lr/document', $this->lrDocument($vehicle))->assertSessionHasNoErrors();

        $lr = LrRegister::latest('id')->firstOrFail();
        $this->assertMatchesRegularExpression('/^\d{4}\d{7}$/', $lr->lr_no);
        $this->assertSame($lr->lr_no, $vehicle->fresh()->lr_no);
        $this->assertSame($vehicle->job_id, $lr->job_id);

        // One live LR per truck: the number it used to carry is let go.
        if ($previous) {
            $this->assertNull(LrRegister::where('lr_no', $previous)->value('job_vehicle_id'));
        }
    }

    public function test_a_truck_of_a_different_type_from_the_indent_is_flagged(): void
    {
        [$placed, $indented] = \App\Models\VehicleType::orderBy('id')->take(2)->get()->all();
        $vehicle = JobVehicle::firstOrFail();
        $vehicle->update(['vehicle_type_id' => $placed->id]);

        $this->actingAs($this->admin())
            ->post('/lr/document', $this->lrDocument($vehicle) + ['indented_vehicle_type_id' => $indented->id])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('warning', "Indent asked for {$indented->name}, but {$placed->name} was placed.");
    }

    public function test_picking_a_vehicle_on_the_new_lr_form_returns_its_job_details(): void
    {
        $vehicle = JobVehicle::with('job.customer')->whereHas('job.customer')->firstOrFail();
        LrRegister::where('job_vehicle_id', $vehicle->id)->update(['job_vehicle_id' => null]);
        $vehicle->update(['weight' => 24.15, 'weight_type' => 'MTS', 'no_of_packages' => 21]);

        $this->actingAs($this->admin())->getJson(route('lr.vehicle-details', ['vehicle' => $vehicle->id]))
            ->assertOk()
            ->assertJsonPath('existing', null)
            ->assertJsonPath('fields.vehicle_no', $vehicle->vehicle_no)
            ->assertJsonPath('fields.consignor_name', $vehicle->job->customer->name)
            ->assertJsonPath('fields.weight_unit', 'MTS')
            ->assertJsonPath('fields.job_vehicle_id', $vehicle->id);
    }

    public function test_picking_a_vehicle_that_already_has_an_lr_points_to_that_lr(): void
    {
        $lr = LrRegister::whereNotNull('job_vehicle_id')->where('status', '!=', 'cancelled')->firstOrFail();

        $this->actingAs($this->admin())->getJson(route('lr.vehicle-details', ['vehicle' => $lr->job_vehicle_id]))
            ->assertOk()
            ->assertJsonPath('existing.lr_no', $lr->lr_no)
            ->assertJsonPath('existing.edit_url', route('lr.edit', $lr));
    }

    public function test_saving_an_lr_fills_the_empty_cargo_route_and_customs_fields_of_its_job(): void
    {
        $vehicle = JobVehicle::firstOrFail();
        $job = $vehicle->job;
        $job->forceFill([
            'item_details' => null, 'gross_weight' => null, 'net_weight' => null, 'no_of_packages' => null, 'packing_type' => null,
            'export_date' => '2026-09-01', 'is_dangerous' => false, 'loading_point_id' => null,
        ])->save();
        LrRegister::where('job_vehicle_id', $vehicle->id)->update(['job_vehicle_id' => null]);
        $from = \App\Models\Location::firstOrFail();

        $this->actingAs($this->admin())->post('/lr/document', [
            'goods_description' => 'PET RESIN AS 20C', 'actual_weight' => 24.15, 'charged_weight' => 24.20, 'weight_unit' => 'MTS',
            'packages_count' => '21 PKGS', 'from_place' => strtoupper($from->name), 'export_date' => '2026-09-20',
            'is_dangerous' => 1, 'imo_class' => '3', 'un_number' => '1263',
        ] + $this->lrDocument($vehicle))->assertSessionHasNoErrors();

        $job->refresh();
        $this->assertSame('PET RESIN AS 20C', $job->item_details);
        $this->assertEqualsWithDelta(24.20, (float) $job->gross_weight, 0.001);
        $this->assertEqualsWithDelta(24.15, (float) $job->net_weight, 0.001);
        $this->assertSame('MTS', $job->weight_type);
        $this->assertSame(21, (int) $job->no_of_packages);
        $this->assertSame('PKGS', $job->packing_type);
        $this->assertSame($from->id, $job->loading_point_id, 'the LR place matches the Locations master by name');
        $this->assertTrue((bool) $job->is_dangerous);
        // Copy-if-empty fields never overwrite the job (weights, packages and volume are road totals instead).
        $this->assertSame('2026-09-01', $job->export_date->toDateString(), 'a job value is never overwritten');
        $this->assertSame('UN1263', LrRegister::latest('id')->value('un_number'));
    }

    public function test_an_lr_cannot_carry_a_shipping_bill_before_compliance_signs_off(): void
    {
        \App\Models\Setting::put('compliance.signoff_before_filing', true);
        $vehicle = JobVehicle::firstOrFail();
        $vehicle->job->forceFill(['compliance_signed_off_at' => null])->save();
        LrRegister::where('job_vehicle_id', $vehicle->id)->update(['job_vehicle_id' => null]);
        $count = LrRegister::count();

        $this->actingAs($this->admin())->post('/lr/document', $this->lrDocument($vehicle) + ['sb_no' => 'EARLY-SB'])
            ->assertSessionHas('error');

        $this->assertSame($count, LrRegister::count());
    }

    public function test_a_road_job_form_neither_sets_nor_clears_what_the_lr_holds(): void
    {
        $job = Job::where('operation_type', 'road')->firstOrFail();
        $job->forceFill(['item_details' => 'FROM THE LR', 'sb_no' => 'SB-FROM-LR', 'is_dangerous' => true, 'imo_class' => '3', 'un_number' => 'UN1263'])->save();

        $this->actingAs($this->admin())->put("/jobs/{$job->id}", [
            'job_date' => $job->job_date->toDateString(), 'financial_year_id' => $job->financial_year_id,
            'billing_entity_id' => $job->billing_entity_id, 'shipment_type' => $job->shipment_type, 'operation_type' => 'road',
            'customer_id' => $job->customer_id, 'exchange_rate' => 1, 'status' => $job->status,
            // Posted anyway (the form switches these off for road): ignored.
            'item_details' => 'TYPED ON THE JOB', 'sb_no' => 'TYPED-SB',
        ])->assertSessionHasNoErrors();

        $job->refresh();
        $this->assertSame('FROM THE LR', $job->item_details);
        $this->assertSame('SB-FROM-LR', $job->sb_no);
        $this->assertTrue((bool) $job->is_dangerous, 'an unticked box on the road form does not clear the flag');
    }

    public function test_a_road_job_page_offers_add_lr_instead_of_add_vehicle(): void
    {
        $job = Job::where('operation_type', 'road')->whereNotIn('status', ['closed', 'cancelled'])->firstOrFail();

        $this->actingAs($this->admin())->get("/jobs/{$job->id}")->assertOk()
            ->assertSee(route('lr.create', ['job_id' => $job->id]), false)
            ->assertDontSee(route('vehicles.create', $job), false);
    }

    public function test_add_lr_from_a_job_fills_the_form_from_the_job(): void
    {
        $job = Job::with('customer')->where('operation_type', 'road')->whereNotIn('status', ['closed', 'cancelled'])->whereHas('customer')->firstOrFail();

        $response = $this->actingAs($this->admin())->get(route('lr.create', ['job_id' => $job->id]))->assertOk();

        $this->assertSame($job->customer->name, $response->viewData('lr')->consignor_name);
        $this->assertSame($job->id, $response->viewData('forJob')->id);
        $this->assertTrue($response->viewData('vehicles')->every(fn ($v) => $v->job_id === $job->id), 'only the job\'s own trucks are offered');
    }

    public function test_saving_an_lr_from_a_job_adds_the_truck_to_the_job_with_its_milestones(): void
    {
        $job = Job::where('operation_type', 'road')->whereNotIn('status', ['closed', 'cancelled'])->firstOrFail();
        $trucks = $job->vehicles()->count();

        $this->actingAs($this->admin())->post('/lr/document', [
            'for_job_id' => $job->id, 'job_vehicle_id' => '', 'vehicle_no' => 'wb 29 a 7948',
            'actual_weight' => 24.15, 'weight_unit' => 'MTS', 'packages_count' => '21 PKGS',
        ] + $this->lrDocument(JobVehicle::firstOrFail()))->assertSessionHasNoErrors();

        $lr = LrRegister::latest('id')->firstOrFail();
        $truck = JobVehicle::findOrFail($lr->job_vehicle_id);

        $this->assertSame($job->id, $truck->job_id);
        $this->assertSame($job->id, $lr->job_id);
        $this->assertSame('WB29A7948', $truck->vehicle_no);
        $this->assertEqualsWithDelta(24.15, (float) $truck->weight, 0.001);
        $this->assertSame(21, (int) $truck->no_of_packages);
        $this->assertSame($lr->lr_no, $truck->lr_no, 'the LR number is stamped on the new truck');
        $this->assertSame($trucks + 1, $job->vehicles()->count());
        $this->assertGreaterThan(0, $truck->milestones()->count(), 'the milestone chain is applied');
    }

    public function test_an_lr_from_a_job_cannot_use_another_jobs_truck(): void
    {
        $job = Job::where('operation_type', 'road')->whereNotIn('status', ['closed', 'cancelled'])->firstOrFail();
        $other = JobVehicle::where('job_id', '!=', $job->id)->firstOrFail();

        $this->actingAs($this->admin())->post('/lr/document', ['for_job_id' => $job->id] + $this->lrDocument($other))
            ->assertSessionHasErrors('job_vehicle_id');
    }

    public function test_opening_a_new_lr_for_a_truck_that_has_one_continues_that_lr(): void
    {
        $lr = LrRegister::whereNotNull('job_vehicle_id')->where('status', '!=', 'cancelled')->firstOrFail();

        $this->actingAs($this->admin())->get(route('lr.create', ['job_vehicle_id' => $lr->job_vehicle_id]))
            ->assertRedirect(route('lr.edit', $lr));
    }

    public function test_moving_an_lr_to_another_truck_clears_the_old_truck(): void
    {
        [$first, $second] = JobVehicle::orderBy('id')->take(2)->get()->all();
        $admin = $this->admin();

        $this->actingAs($admin)->post('/lr/document', $this->lrDocument($first))->assertSessionHasNoErrors();
        $lr = LrRegister::latest('id')->firstOrFail();
        $this->assertSame($lr->lr_no, $first->fresh()->lr_no);

        $this->actingAs($admin)
            ->put("/lr/{$lr->id}", $this->lrDocument($second))
            ->assertSessionHasNoErrors();

        $this->assertNull($first->fresh()->lr_no);
        $this->assertSame($lr->lr_no, $second->fresh()->lr_no);
        $this->assertSame($second->id, $lr->fresh()->job_vehicle_id);
    }

    public function test_a_filled_in_lr_is_never_displaced_by_a_second_one_on_the_same_truck(): void
    {
        $vehicle = JobVehicle::firstOrFail();
        $admin = $this->admin();

        $this->actingAs($admin)->post('/lr/document', $this->lrDocument($vehicle))->assertSessionHasNoErrors();
        $first = LrRegister::latest('id')->firstOrFail();
        $count = LrRegister::count();

        $this->actingAs($admin)
            ->post('/lr/document', $this->lrDocument($vehicle))
            ->assertSessionHasErrors('job_vehicle_id');

        $this->assertSame($count, LrRegister::count());
        $this->assertSame($first->lr_no, $vehicle->fresh()->lr_no);
    }

    public function test_cancelling_an_lr_takes_it_off_the_truck(): void
    {
        $vehicle = JobVehicle::firstOrFail();
        $lr = LrRegister::where('job_vehicle_id', $vehicle->id)->firstOrFail();

        $this->actingAs($this->admin())
            ->patch("/lr/{$lr->id}/cancel", ['remarks' => 'Printed on the wrong stationery'])
            ->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $lr->fresh()->status);
        $this->assertNull($lr->fresh()->job_vehicle_id);
        $this->assertNull($vehicle->fresh()->lr_no);
    }

    public function test_the_reconcile_command_reports_by_default_and_fixes_only_when_told_to(): void
    {
        $vehicle = JobVehicle::firstOrFail();

        // Recreate the old state: a number typed on the vehicle, nothing on the register.
        LrRegister::where('lr_no', $vehicle->lr_no)->delete();
        JobVehicle::whereKey($vehicle->id)->update(['lr_no' => 'ORPHAN77']);

        $this->artisan('lr:reconcile')->assertSuccessful();
        $this->assertNull(LrRegister::where('lr_no', 'ORPHAN77')->first(), 'a dry run must not write');

        $this->artisan('lr:reconcile', ['--apply' => true])->assertSuccessful();

        $row = LrRegister::where('lr_no', 'ORPHAN77')->firstOrFail();
        $this->assertSame($vehicle->id, $row->job_vehicle_id);
        $this->assertSame($vehicle->job_id, $row->job_id);
    }

    public function test_the_cover_sheet_prints_for_a_job_whose_chain_has_no_border_milestones(): void
    {
        // A domestic, sea, air or rail chain has no Kalitala / CWC / Benapole steps.
        $job = Job::firstOrFail();
        JobMilestone::where('job_id', $job->id)
            ->whereIn('code', ['kt_entry', 'cwc_entry', 'customs_clearance', 'export', 'bnd_entry'])
            ->delete();

        $this->actingAs($this->admin())->get("/jobs/{$job->id}/cover-sheet")->assertOk();
    }

    // -------------------------------------------------------------- deleting a job

    public function test_a_job_with_an_invoice_cannot_be_deleted(): void
    {
        $admin = $this->admin();
        $job = CostSheet::firstOrFail()->job;

        foreach (app(BillingGate::class)->check($job)['missing'] as $type) {
            $job->documentSubmissions()->create([
                'document_type_id' => $type->id,
                'state' => 'received',
                'received_on' => now()->toDateString(),
            ]);
        }

        app(InvoiceBuilder::class)->draftFromJob($job->fresh(), $admin->id);

        $this->actingAs($admin)->delete("/jobs/{$job->id}")->assertSessionHas('error');

        $this->assertNull($job->fresh()->deleted_at);
    }

    public function test_a_job_with_an_approved_expense_cannot_be_deleted(): void
    {
        $expense = ExpenseEntry::firstOrFail();
        $expense->forceFill(['status' => 'approved'])->save();

        $this->actingAs($this->admin())
            ->delete("/jobs/{$expense->job_id}")
            ->assertSessionHas('error');

        $this->assertNotNull(Job::find($expense->job_id));
    }

    public function test_a_job_with_no_money_attached_can_still_be_deleted(): void
    {
        // Every seeded job carries approved expenses, so strip one back to a bare booking.
        $job = Job::firstOrFail();
        ExpenseEntry::where('job_id', $job->id)->delete();
        $this->assertSame([], $job->fresh()->deletionBlockers());

        $this->actingAs($this->admin())->delete("/jobs/{$job->id}")->assertSessionHas('success');

        $this->assertSoftDeleted($job);
    }
}
