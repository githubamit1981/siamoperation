<?php

namespace Tests\Feature;

use App\Models\DocumentChecklistItem;
use App\Models\DocumentChecklistTemplate;
use App\Models\DocumentType;
use App\Models\JobMilestone;
use App\Models\MilestoneTemplate;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Milestone-chain and checklist editors, the settings screen, and the idle sign-out. */
class TemplateAndSettingsTest extends TestCase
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

    private function chain(array $names, array $extra = []): array
    {
        return [
            'name' => 'Test chain', 'operation_type' => 'road', 'shipment_type' => 'export', 'is_active' => 1,
            'items' => collect($names)->map(fn ($n) => ['name' => $n, 'is_mandatory' => 1, 'captures_time' => 1])->all() + $extra,
        ];
    }

    public function test_the_template_screens_load(): void
    {
        $admin = $this->admin();
        $chain = MilestoneTemplate::firstOrFail();
        $list = DocumentChecklistTemplate::firstOrFail();

        foreach (['/templates', '/templates/milestones/create', "/templates/milestones/{$chain->id}/edit", '/templates/checklists/create', "/templates/checklists/{$list->id}/edit"] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_a_new_milestone_chain_is_saved_in_order(): void
    {
        $response = $this->actingAs($this->admin())->post('/templates/milestones', $this->chain(['Reporting', 'Loading', 'Delivered']));

        $chain = MilestoneTemplate::where('name', 'Test chain')->firstOrFail();
        $response->assertRedirect(route('templates.milestones.edit', $chain));
        $this->assertSame(['Reporting', 'Loading', 'Delivered'], $chain->items->pluck('name')->all());
        $this->assertSame([1, 2, 3], $chain->items->pluck('sequence')->all());
    }

    public function test_reordering_and_renaming_keeps_existing_rows_and_their_links(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/templates/milestones', $this->chain(['A', 'B', 'C']));
        $chain = MilestoneTemplate::where('name', 'Test chain')->firstOrFail();
        [$a, $b, $c] = $chain->items->all();

        $this->actingAs($admin)->put("/templates/milestones/{$chain->id}", [
            'name' => 'Test chain', 'operation_type' => 'road', 'shipment_type' => 'export', 'is_active' => 1,
            'items' => [
                ['id' => $c->id, 'name' => 'C first'],
                ['id' => $a->id, 'name' => 'A second'],
                ['id' => $b->id, 'name' => 'B third'],
            ],
        ])->assertRedirect();

        $chain->refresh();
        $this->assertSame(['C first', 'A second', 'B third'], $chain->items->pluck('name')->all());
        $this->assertSame([$c->id, $a->id, $b->id], $chain->items->pluck('id')->all());
    }

    public function test_a_milestone_that_vehicles_have_reached_cannot_be_removed(): void
    {
        $admin = $this->admin();
        $reached = JobMilestone::whereNotNull('milestone_template_item_id')->firstOrFail();
        $item = $reached->templateItem ?? \App\Models\MilestoneTemplateItem::findOrFail($reached->milestone_template_item_id);
        $chain = $item->template ?? MilestoneTemplate::findOrFail($item->milestone_template_id);

        $keep = $chain->items->where('id', '!=', $item->id)->map(fn ($i) => ['id' => $i->id, 'name' => $i->name])->values()->all();

        $this->actingAs($admin)->put("/templates/milestones/{$chain->id}", [
            'name' => $chain->name, 'operation_type' => $chain->operation_type, 'shipment_type' => $chain->shipment_type, 'is_active' => 1,
            'items' => $keep,
        ])->assertSessionHasErrors('items');

        $this->assertDatabaseHas('milestone_template_items', ['id' => $item->id]);
    }

    public function test_only_one_step_can_start_the_detention_clock(): void
    {
        $this->actingAs($this->admin())->post('/templates/milestones', [
            'name' => 'Two starts', 'operation_type' => 'road', 'shipment_type' => 'export',
            'items' => [['name' => 'One', 'is_detention_start' => 1], ['name' => 'Two', 'is_detention_start' => 1]],
        ])->assertSessionHasErrors('items');

        $this->assertDatabaseMissing('milestone_templates', ['name' => 'Two starts']);
    }

    public function test_a_chain_used_by_a_lane_cannot_be_deleted(): void
    {
        $lane = \App\Models\TradeLane::whereNotNull('milestone_template_id')->firstOrFail();

        $this->actingAs($this->admin())->delete("/templates/milestones/{$lane->milestone_template_id}")->assertSessionHas('error');
        $this->assertNotNull(MilestoneTemplate::find($lane->milestone_template_id));
    }

    public function test_a_checklist_is_saved_with_its_billing_flags(): void
    {
        $types = DocumentType::orderBy('id')->take(3)->get();

        $this->actingAs($this->admin())->post('/templates/checklists', [
            'name' => 'Test list', 'shipment_type' => 'domestic', 'is_active' => 1,
            'items' => [
                ['document_type_id' => $types[0]->id, 'is_mandatory' => 1, 'blocks_billing' => 1],
                ['document_type_id' => $types[1]->id],
                ['document_type_id' => $types[1]->id],   // a duplicate is ignored
                ['document_type_id' => ''],              // a blank row is ignored
            ],
        ])->assertRedirect();

        $list = DocumentChecklistTemplate::where('name', 'Test list')->firstOrFail();
        $items = DocumentChecklistItem::where('document_checklist_template_id', $list->id)->orderBy('sort_order')->get();

        $this->assertCount(2, $items);
        $this->assertTrue($items[0]->blocks_billing);
        $this->assertFalse($items[1]->is_mandatory);
    }

    public function test_an_empty_checklist_is_refused(): void
    {
        $this->actingAs($this->admin())->post('/templates/checklists', [
            'name' => 'Empty', 'shipment_type' => 'export', 'items' => [['document_type_id' => '']],
        ])->assertSessionHasErrors('items');

        $this->assertDatabaseMissing('document_checklist_templates', ['name' => 'Empty']);
    }

    public function test_operation_staff_cannot_edit_templates(): void
    {
        $operation = User::where('email', 'road.admin@example.com')->firstOrFail();
        $operation->forceFill(['must_change_password' => false])->save();
        $chain = MilestoneTemplate::firstOrFail();

        $this->actingAs($operation)->put("/templates/milestones/{$chain->id}", $this->chain(['X']))->assertForbidden();
    }

    public function test_settings_are_saved_and_audited(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('/settings')->assertOk()->assertSee('idle minutes');

        $this->actingAs($admin)->put('/settings', ['security_idle_timeout_minutes' => 15])->assertRedirect();

        $this->assertSame(15, Setting::get('security.idle_timeout_minutes', 30));
        // The unchecked switch means "off".
        $this->assertFalse(Setting::get('jobs.auto_status', true));
        $this->assertDatabaseHas('activity_logs', ['auditable_type' => Setting::class, 'description' => 'security.idle_timeout_minutes']);
    }

    public function test_a_settings_value_out_of_range_is_refused(): void
    {
        $this->actingAs($this->admin())->put('/settings', ['security_idle_timeout_minutes' => 99999])
            ->assertSessionHasErrors('security_idle_timeout_minutes');
    }

    public function test_an_idle_session_is_signed_out(): void
    {
        $admin = $this->admin();
        Setting::put('security.idle_timeout_minutes', 10);

        $this->actingAs($admin)->withSession(['last_activity_at' => now()->subMinutes(11)->timestamp])
            ->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_an_active_session_stays_signed_in_and_zero_disables_the_limit(): void
    {
        $admin = $this->admin();
        Setting::put('security.idle_timeout_minutes', 10);

        $this->actingAs($admin)->withSession(['last_activity_at' => now()->subMinutes(5)->timestamp])
            ->get('/dashboard')->assertOk();

        Setting::put('security.idle_timeout_minutes', 0);
        $this->actingAs($admin)->withSession(['last_activity_at' => now()->subDays(3)->timestamp])
            ->get('/dashboard')->assertOk();
    }
}
