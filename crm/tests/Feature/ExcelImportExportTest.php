<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\CountryState;
use App\Models\Designation;
use App\Models\ImportBatch;
use App\Models\ItcHsCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/** Loading masters from a sheet, with row-level reports, and exporting reports to Excel. */
class ExcelImportExportTest extends TestCase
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

    /** @param array<int, array<int, mixed>> $rows */
    private function workbook(array $rows, string $name = 'sheet.xlsx'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'xl') . '.xlsx';
        $writer = new Writer();
        $writer->openToFile($path);

        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }

        $writer->close();

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function upload(string $master, UploadedFile $file, bool $checkOnly = false): ImportBatch
    {
        $this->actingAs($this->admin())->post('/imports', [
            'master' => $master, 'file' => $file, 'check_only' => $checkOnly ? 1 : 0,
        ])->assertRedirect();

        return ImportBatch::latest('id')->firstOrFail();
    }

    public function test_a_template_downloads_with_the_masters_column_headings(): void
    {
        $response = $this->actingAs($this->admin())->get('/imports/template/designations')->assertOk();

        $this->assertStringContainsString('spreadsheetml', $response->headers->get('content-type'));
        $this->assertStringStartsWith('PK', $response->getFile()->getContent());
    }

    public function test_the_upload_screen_and_result_screen_load(): void
    {
        $admin = $this->admin();
        $batch = $this->upload('designations', $this->workbook([['Designation', 'Description'], ['Dispatch Lead', 'Runs the yard']]));

        $this->actingAs($admin)->get('/imports')->assertOk()->assertSee('Recent imports');
        $this->actingAs($admin)->get("/imports/{$batch->id}")->assertOk()->assertSee('Import result');
    }

    public function test_good_rows_are_saved_and_bad_rows_are_reported_by_line(): void
    {
        $batch = $this->upload('designations', $this->workbook([
            ['Designation', 'Description', 'Active'],
            ['Dispatch Lead', 12345, 'Yes'],
            ['', 'no name given', 'Yes'],
            ['Yard Supervisor', 'Runs the yard', 'No'],
        ]));

        $this->assertSame(3, $batch->total_rows);
        $this->assertSame(2, $batch->imported_rows);
        $this->assertSame(1, $batch->failed_rows);
        $this->assertSame(3, $batch->errors[0]['row']);            // the header is line 1, so the row with no name is line 3
    }

    public function test_a_typed_state_name_in_a_vendor_import_resolves_to_a_real_state_not_a_string_in_the_id_column(): void
    {
        $india = \App\Models\Country::where('iso2', 'IN')->firstOrFail();
        $existingState = \App\Models\CountryState::where('country_id', $india->id)->firstOrFail();

        $batch = $this->upload('vendors', $this->workbook([
            ['Vendor code', 'Vendor name', 'Country', 'State'],
            ['IMPVEN1', 'Import Vendor One', 'India', $existingState->name],
            ['IMPVEN2', 'Import Vendor Two', 'India', 'Freshly Typed State'],
        ]));

        $this->assertSame(0, $batch->failed_rows, 'Row errors: ' . json_encode($batch->errors));
        $this->assertSame(2, $batch->imported_rows);

        $this->assertDatabaseHas('vendors', ['code' => 'IMPVEN1', 'country_state_id' => $existingState->id]);
        $this->assertDatabaseHas('country_states', ['country_id' => $india->id, 'name' => 'Freshly Typed State']);
        $this->assertDatabaseHas('vendors', [
            'code' => 'IMPVEN2',
            'country_state_id' => \App\Models\CountryState::where('name', 'Freshly Typed State')->value('id'),
        ]);
    }

    public function test_numbers_typed_into_text_columns_are_kept_as_text_and_active_flags_are_read(): void
    {
        $this->upload('designations', $this->workbook([['Designation', 'Description', 'Active'], ['Numeric Notes', 12345, 'No']]));

        $row = Designation::where('name', 'Numeric Notes')->firstOrFail();
        $this->assertSame('12345', $row->description);
        $this->assertFalse($row->is_active);
    }

    public function test_check_only_reports_without_saving(): void
    {
        $before = Designation::count();

        $batch = $this->upload('designations', $this->workbook([['Designation'], ['Checked Only'], ['']]), true);

        $this->assertTrue($batch->check_only);
        $this->assertSame(1, $batch->total_rows);
        $this->assertSame(0, $batch->imported_rows);
        $this->assertSame($before, Designation::count());
    }

    public function test_a_lookup_column_is_matched_by_name_and_an_unknown_name_is_a_row_error(): void
    {
        $india = Country::where('iso2', 'IN')->firstOrFail();

        $batch = $this->upload('states', $this->workbook([
            ['Country', 'State name', 'Short code', 'GST state code (2 digits)'],
            [strtolower($india->name), 'Test State', 'TS', '99'],
            ['Atlantis', 'Nowhere', 'NW', '98'],
        ]));

        $this->assertSame(1, $batch->imported_rows);
        $this->assertSame($india->id, CountryState::where('name', 'Test State')->firstOrFail()->country_id);
        $this->assertStringContainsString('"Atlantis" was not found', $batch->errors[0]['messages'][0]);
    }

    public function test_duplicates_within_the_sheet_and_against_existing_data_are_refused(): void
    {
        ItcHsCode::create(['hs_code' => '7113', 'description' => 'Already there', 'policy' => 'restricted']);

        $batch = $this->upload('itc-hs-codes', $this->workbook([
            ['HS code (2, 4, 6 or 8 digits)', 'Description', 'Policy'],
            [7113, 'Jewellery again', 'restricted'],
            [9306, 'Ammunition', 'Prohibited'],
            [9306, 'Ammunition twice', 'prohibited'],
        ]));

        $this->assertSame(1, $batch->imported_rows);
        $this->assertSame(2, $batch->failed_rows);
        $this->assertDatabaseHas('itc_hs_codes', ['hs_code' => '9306', 'policy' => 'prohibited']);
        $this->assertStringContainsString('Repeats', collect($batch->errors)->pluck('messages')->flatten()->implode(' '));
    }

    public function test_a_sheet_missing_a_required_column_is_rejected_whole(): void
    {
        $before = Designation::count();

        $batch = $this->upload('designations', $this->workbook([['Description'], ['Only a description']]));

        $this->assertSame(0, $batch->imported_rows);
        $this->assertStringContainsString('no column for: Designation', $batch->errors[0]['messages'][0]);
        $this->assertSame($before, Designation::count());
    }

    public function test_unrecognised_columns_are_noted_not_fatal(): void
    {
        $batch = $this->upload('designations', $this->workbook([['Designation', 'Favourite colour'], ['Colour Tester', 'blue']]));

        $this->assertSame(1, $batch->imported_rows);
        $this->assertStringContainsString('Favourite colour', $batch->notes[0]);
    }

    public function test_a_csv_file_loads_too(): void
    {
        $file = UploadedFile::fake()->createWithContent('roles.csv', "Designation,Description\nCSV Clerk,From csv\n");

        $batch = $this->upload('designations', $file);

        $this->assertSame(1, $batch->imported_rows);
        $this->assertDatabaseHas('designations', ['name' => 'CSV Clerk']);
    }

    public function test_masters_that_cannot_be_created_by_hand_cannot_be_imported(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('/imports/template/number-sequences')->assertNotFound();
        $this->actingAs($admin)->post('/imports', ['master' => 'number-sequences', 'file' => $this->workbook([['x']])])->assertNotFound();
    }

    public function test_only_those_who_can_create_masters_can_import(): void
    {
        $operation = User::where('email', 'road.admin@example.com')->firstOrFail();
        $operation->forceFill(['must_change_password' => false])->save();

        // Operation is view-only across every Master Data group, so it holds none of the seven create rights.
        $this->assertFalse(\App\Http\Controllers\MasterDataController::anyMasterPermission($operation, 'create'));
        $this->actingAs($operation)->get('/imports')->assertForbidden();
    }

    public function test_import_is_scoped_to_the_groups_a_role_may_create(): void
    {
        $operation = User::where('email', 'road.admin@example.com')->firstOrFail();
        $operation->forceFill(['must_change_password' => false])->save();

        // A personal override: this one user may create Fleet masters only, not Parties or anything else.
        $fleetCreate = \App\Models\Permission::where('name', 'masters_fleet.create')->firstOrFail();
        $operation->permissionOverrides()->attach($fleetCreate->id, ['granted' => true]);
        $operation->load('permissionOverrides');

        $response = $this->actingAs($operation)->get('/imports')->assertOk();
        $response->assertSee('Vehicles')->assertDontSee('Customers');

        $this->actingAs($operation)->get('/imports/template/vehicles')->assertOk();
        $this->actingAs($operation)->get('/imports/template/customers')->assertForbidden();
    }

    public function test_a_report_exports_to_an_excel_workbook(): void
    {
        $admin = $this->admin();
        $from = now()->subYear()->toDateString();
        $to = now()->addDay()->toDateString();

        $response = $this->actingAs($admin)->get("/reports/performance?from={$from}&to={$to}&export=xlsx")->assertOk();

        $this->assertStringContainsString('spreadsheetml', $response->headers->get('content-type'));
        $this->assertStringStartsWith('PK', $response->streamedContent());
    }
}
