<?php

namespace Tests\Feature;

use App\Models\CostSheet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A quotation's sale charges can be changed or removed from its page, and the job made from it follows at once. */
class QuotationLineEditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin);
    }

    private function quotedJob(): \App\Models\Job
    {
        $job = CostSheet::firstOrFail()->job;
        $this->assertNotNull($job->quotation, 'the seeded cost sheet job comes from a quotation');

        return $job;
    }

    public function test_changing_a_charge_updates_the_quotation_total_and_the_jobs_cost_sheet_at_once(): void
    {
        $job = $this->quotedJob();
        $quotation = $job->quotation;
        $line = $quotation->lines()->firstOrFail();
        $before = (float) $job->costSheet->fresh()->revenue_total_inr;

        $this->get("/quotations/{$quotation->id}")->assertOk()->assertSee('Edit charge')->assertSee('updates job ' . $job->job_no, false);

        $newRate = (float) $line->rate + 1000;
        $this->put("/quotations/{$quotation->id}/lines/{$line->id}", [
            'charge_head_id' => $line->charge_head_id, 'vehicle_type_id' => $line->vehicle_type_id, 'description' => 'Freight (revised)',
            'basis' => $line->basis, 'quantity' => (float) $line->quantity, 'rate' => $newRate,
        ])->assertSessionHas('success');

        $line->refresh();
        $this->assertSame('Freight (revised)', $line->description);
        $this->assertEqualsWithDelta($newRate * (float) $line->quantity, (float) $line->amount, 0.01);
        $this->assertEqualsWithDelta((float) $quotation->lines()->sum('amount'), (float) $quotation->fresh()->grand_total, 0.01);
        $this->assertNotEqualsWithDelta($before, (float) $job->costSheet->fresh()->revenue_total_inr, 0.01, 'the cost sheet sell moved with the rate');
    }

    public function test_a_charge_can_be_removed_even_the_last_one_and_a_new_one_added(): void
    {
        $quotation = $this->quotedJob()->quotation;
        $count = $quotation->lines()->count();

        if ($count < 2) {
            $copy = $quotation->lines()->first()->replicate();
            $copy->save();
            $count++;
        }

        $line = $quotation->lines()->latest('id')->first();
        $this->delete("/quotations/{$quotation->id}/lines/{$line->id}")->assertSessionHas('success');
        $this->assertSame($count - 1, $quotation->lines()->count());
        $this->assertEqualsWithDelta((float) $quotation->lines()->sum('amount'), (float) $quotation->fresh()->grand_total, 0.01);

        $quotation->lines()->where('id', '!=', $quotation->lines()->value('id'))->delete();
        $last = $quotation->lines()->firstOrFail();

        // The only charge shows its bin too, and goes: the quotation and the job's sell drop to nil.
        $this->get("/quotations/{$quotation->id}")->assertOk()->assertSee('Remove ' . $last->description, false)->assertSee('It is the only charge');
        $this->delete("/quotations/{$quotation->id}/lines/{$last->id}")->assertSessionHas('success');
        $this->assertSame(0, $quotation->lines()->count());
        $this->assertEqualsWithDelta(0, (float) $quotation->fresh()->grand_total, 0.01);
        $job = $quotation->jobs()->firstOrFail();
        // Only the quoted sell goes; the job's own detention charge stays.
        $sheet = $job->costSheet()->first();
        $this->assertEqualsWithDelta(0, (float) $sheet->lines()->where('line_key', 'head:' . $last->charge_head_id)->sum('sale_amount'), 0.01);
        $this->assertEqualsWithDelta((float) $sheet->lines()->where('description', 'Detention Charges')->sum('sale_amount'), (float) $sheet->revenue_total_inr, 0.01);
        $revenueBefore = (float) $sheet->revenue_total_inr;

        // A charge is added back from the same page, and the job sells it at once.
        $this->get("/quotations/{$quotation->id}")->assertOk()->assertSee('Add charge');
        $head = \App\Models\ChargeHead::firstOrFail();
        $this->post("/quotations/{$quotation->id}/lines", ['charge_head_id' => $head->id, 'description' => '', 'basis' => 'lumpsum', 'quantity' => 1, 'rate' => 2500])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $added = $quotation->lines()->firstOrFail();
        $this->assertSame($head->name, $added->description);
        $this->assertSame($quotation->currency_id, $added->currency_id);
        $this->assertEqualsWithDelta(2500, (float) $quotation->fresh()->grand_total, 0.01);
        $this->assertEqualsWithDelta($revenueBefore + 2500, (float) $job->costSheet()->first()->revenue_total_inr, 0.01);
    }

    public function test_a_closed_job_or_locked_cost_sheet_stops_the_change_and_other_quotations_lines_are_refused(): void
    {
        $job = $this->quotedJob();
        $quotation = $job->quotation;
        $line = $quotation->lines()->firstOrFail();
        $payload = ['basis' => $line->basis, 'quantity' => 1, 'rate' => 5, 'description' => 'X'];

        $job->costSheet->update(['status' => 'locked']);
        $this->put("/quotations/{$quotation->id}/lines/{$line->id}", $payload)->assertSessionHas('error');
        $this->get("/quotations/{$quotation->id}")->assertOk()->assertDontSee('Edit charge')->assertSee('is locked');

        $job->costSheet->update(['status' => 'draft']);
        $job->forceFill(['status' => 'closed'])->save();
        $this->put("/quotations/{$quotation->id}/lines/{$line->id}", $payload)->assertSessionHas('error');
        $this->assertNotSame('X', $line->fresh()->description);

        // A line must belong to the quotation in the address.
        $other = \App\Models\Quotation::whereKeyNot($quotation->id)->firstOrFail();
        $this->put("/quotations/{$other->id}/lines/{$line->id}", $payload)->assertNotFound();
    }

    public function test_a_user_without_quotation_edit_rights_cannot_change_charges(): void
    {
        $quotation = $this->quotedJob()->quotation;
        $line = $quotation->lines()->firstOrFail();
        // A role with no rights at all: it may not change a charge.
        $role = \App\Models\Role::create(['name' => 'Viewer', 'slug' => 'viewer-test', 'is_active' => true]);
        $viewer = User::factory()->create(['role_id' => $role->id, 'must_change_password' => false]);
        $this->assertFalse($viewer->hasPermission('quotations.edit'));

        $response = $this->actingAs($viewer)->delete("/quotations/{$quotation->id}/lines/{$line->id}");
        $this->assertContains($response->status(), [302, 403], 'turned away');
        $response->assertSessionMissing('success');
        $this->assertNotNull($line->fresh(), 'the charge is still there');
    }

    public function test_only_admin_removes_a_charge_others_with_edit_rights_may_still_change_it(): void
    {
        $quotation = $this->quotedJob()->quotation;
        $line = $quotation->lines()->firstOrFail();
        $ops = User::factory()->create(['role_id' => \App\Models\Role::where('slug', 'operation')->value('id'), 'must_change_password' => false, 'is_active' => true]);
        $ops->role->permissions()->syncWithoutDetaching(\App\Models\Permission::whereIn('slug', ['quotations.view', 'quotations.edit'])->pluck('id'));
        $ops->unsetRelation('role');
        $this->assertTrue($ops->hasPermission('quotations.edit'));
        $this->assertFalse($ops->isAdmin());

        $this->actingAs($ops)->get("/quotations/{$quotation->id}")->assertOk()->assertSee('Edit charge')->assertDontSee('Remove this charge');
        $this->actingAs($ops)->delete("/quotations/{$quotation->id}/lines/{$line->id}")->assertForbidden();
        $this->assertNotNull($line->fresh());
    }
}
