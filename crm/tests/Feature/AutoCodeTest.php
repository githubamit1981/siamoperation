<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\NumberSequence;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/**
 * Customer, Vendor and Agent codes are assigned automatically (SLPLC001, SLPLV001, SLPLA001, ...), from the
 * same numbering series used for job and invoice numbers - never typed by hand on the form.
 */
class AutoCodeTest extends TestCase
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

    public function test_a_new_customer_is_given_the_next_code_in_its_own_series(): void
    {
        $this->actingAs($this->admin())->post('/masters/customers', ['name' => 'First Customer', 'sanction_status' => 'clear'])->assertRedirect();
        $this->actingAs($this->admin())->post('/masters/customers', ['name' => 'Second Customer', 'sanction_status' => 'clear'])->assertRedirect();

        $this->assertDatabaseHas('customers', ['name' => 'First Customer', 'code' => 'SLPLC001']);
        $this->assertDatabaseHas('customers', ['name' => 'Second Customer', 'code' => 'SLPLC002']);
    }

    public function test_a_new_vendor_is_given_the_next_code_in_its_own_series(): void
    {
        $this->actingAs($this->admin())->post('/masters/vendors', ['name' => 'First Vendor'])->assertRedirect();

        $this->assertDatabaseHas('vendors', ['name' => 'First Vendor', 'code' => 'SLPLV001']);
    }

    public function test_a_new_agent_is_given_the_next_code_in_its_own_series(): void
    {
        $this->actingAs($this->admin())->post('/masters/agents', ['name' => 'First Agent'])->assertRedirect();

        $this->assertDatabaseHas('agents', ['name' => 'First Agent', 'code' => 'SLPLA001']);
    }

    public function test_the_three_series_number_independently_of_each_other(): void
    {
        $this->actingAs($this->admin())->post('/masters/customers', ['name' => 'A Customer', 'sanction_status' => 'clear'])->assertRedirect();
        $this->actingAs($this->admin())->post('/masters/vendors', ['name' => 'A Vendor'])->assertRedirect();
        $this->actingAs($this->admin())->post('/masters/agents', ['name' => 'An Agent'])->assertRedirect();

        // Each is still its own first number, not sharing one counter across the three masters.
        $this->assertDatabaseHas('customers', ['code' => 'SLPLC001']);
        $this->assertDatabaseHas('vendors', ['code' => 'SLPLV001']);
        $this->assertDatabaseHas('agents', ['code' => 'SLPLA001']);
    }

    public function test_a_code_typed_directly_in_a_request_is_still_respected_not_overwritten(): void
    {
        // The form field is read-only, but an explicit code (e.g. from an import) is never replaced.
        $this->actingAs($this->admin())->post('/masters/vendors', [
            'code' => 'LEGACY-001', 'name' => 'Migrated Vendor',
        ])->assertRedirect();

        $this->assertDatabaseHas('vendors', ['name' => 'Migrated Vendor', 'code' => 'LEGACY-001']);
        $this->assertDatabaseMissing('vendors', ['code' => 'SLPLV001']);
    }

    public function test_editing_an_existing_customer_never_changes_its_code(): void
    {
        $customer = Customer::create(['code' => 'SLPLC001', 'name' => 'Original Name', 'is_active' => true]);

        $this->actingAs($this->admin())->put("/masters/customers/{$customer->id}", [
            'name' => 'Renamed Customer', 'sanction_status' => 'clear',
        ])->assertRedirect();

        $this->assertSame('SLPLC001', $customer->fresh()->code);
        $this->assertSame('Renamed Customer', $customer->fresh()->name);
    }

    public function test_the_code_field_is_read_only_on_both_the_create_and_edit_screens(): void
    {
        $admin = $this->admin();
        $vendor = Vendor::create(['code' => 'SLPLV001', 'name' => 'Existing Vendor', 'is_active' => true]);

        $this->actingAs($admin)->get('/masters/vendors/create')->assertOk()->assertSee('id="f-code" type="text" name="code" value="" readonly', false);
        $this->actingAs($admin)->get("/masters/vendors/{$vendor->id}/edit")->assertOk()
            ->assertSee('id="f-code" type="text" name="code" value="SLPLV001" readonly', false);
    }

    public function test_importing_vendors_generates_codes_for_blank_rows_and_keeps_given_ones(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xl') . '.xlsx';
        $writer = new Writer();
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['Vendor code', 'Vendor name']));
        $writer->addRow(Row::fromValues(['', 'Auto Coded Vendor']));
        $writer->addRow(Row::fromValues(['OLDSYS-9', 'Legacy Coded Vendor']));
        $writer->close();
        $file = new UploadedFile($path, 'vendors.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->actingAs($this->admin())->post('/imports', ['master' => 'vendors', 'file' => $file])->assertRedirect();

        $this->assertDatabaseHas('vendors', ['name' => 'Auto Coded Vendor', 'code' => 'SLPLV001']);
        $this->assertDatabaseHas('vendors', ['name' => 'Legacy Coded Vendor', 'code' => 'OLDSYS-9']);
    }

    public function test_a_check_only_import_does_not_consume_a_number_from_the_series(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xl') . '.xlsx';
        $writer = new Writer();
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['Vendor code', 'Vendor name']));
        $writer->addRow(Row::fromValues(['', 'Preview Only Vendor']));
        $writer->close();
        $file = new UploadedFile($path, 'vendors.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->actingAs($this->admin())->post('/imports', ['master' => 'vendors', 'file' => $file, 'check_only' => 1])->assertRedirect();

        $this->assertDatabaseMissing('vendors', ['name' => 'Preview Only Vendor']);
        $this->assertNull(NumberSequence::where('document_type', 'vendor')->first(), 'A check-only import must not touch the real series.');

        // The series still starts at 1 afterwards, proving nothing was silently reserved by the preview.
        $this->actingAs($this->admin())->post('/masters/vendors', ['name' => 'Real Vendor'])->assertRedirect();
        $this->assertDatabaseHas('vendors', ['name' => 'Real Vendor', 'code' => 'SLPLV001']);
    }

    public function test_a_check_only_import_of_a_new_state_does_not_create_it(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xl') . '.xlsx';
        $writer = new Writer();
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['Vendor code', 'Vendor name', 'Country', 'State']));
        $writer->addRow(Row::fromValues(['', 'State Preview Vendor', 'India', 'Totally New Preview State']));
        $writer->close();
        $file = new UploadedFile($path, 'vendors.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->actingAs($this->admin())->post('/imports', ['master' => 'vendors', 'file' => $file, 'check_only' => 1])->assertRedirect();

        $this->assertDatabaseMissing('country_states', ['name' => 'Totally New Preview State']);
    }
}
