<?php

namespace Tests\Feature;

use App\Models\BillingEntity;
use App\Models\Consignee;
use App\Models\JobVehicle;
use App\Models\LrRegister;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Lorry Receipt is a statutory document the client hands to a driver, so
 * the printed form has to carry every field their own LR carries, and the PDF
 * has to be downloadable the moment it is saved.
 */
class LorryReceiptTest extends TestCase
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

    /** Built from the client's own LR 2627276. */
    private function sampleLr(array $overrides = []): LrRegister
    {
        return LrRegister::create(array_merge([
            'lr_no' => '2627276',
            'serial_no' => 2627276,
            'billing_entity_id' => BillingEntity::where('short_code', 'SLPL')->value('id'),
            'lr_date' => '2026-09-15',
            'status' => 'used',
            'consignor_name' => 'GREENFIELD FEEDS PVT LTD. ODISHA',
            'consignor_gstin' => '21AADCG4004G1ZD',
            'consignee_name' => 'GREENFIELD FEEDS PVT LTD ODISHA-WEST BENGAL',
            'consignee_gstin' => '19AADCG4004G1ZY',
            'delivery_at_name' => 'EXAMPLE LOGISTICS PVT LTD',
            'delivery_at_address' => 'Mondal Para, Bongaon',
            'delivery_at_state' => 'W.B',
            'from_place' => 'ODISHA',
            'to_place' => 'MALDA',
            'vehicle_no' => 'WB33F1743',
            'packages_count' => '1200 BAGS',
            'goods_description' => 'CARPMAX 22/3 -3 mm(LP)- 25 KG BAG',
            'actual_weight' => 30040,
            'charged_weight' => 30040,
            'weight_unit' => 'KGS',
            'weight_is_fixed' => true,
            'order_no' => '137/OD/SFF/26-27',
            'order_date' => '2026-09-15',
            'risk_type' => 'owner',
            'freight_terms' => 'to_pay',
        ], $overrides));
    }

    public function test_the_printed_form_carries_every_field_from_the_client_lr(): void
    {
        $admin = $this->admin();
        $lr = $this->sampleLr();

        $response = $this->actingAs($admin)->get("/lr/{$lr->id}/print")->assertOk();

        foreach ([
            'SUBJECT TO WEST BENGAL JURISDICTION ONLY',
            'EXAMPLE LOGISTICS PRIVATE LIMITED',
            'Room No. 101, Example House, 1st Floor, 1 Sample Road',
            '19AAACS5005S1ZX',
            'U63040WB2019PTC000001',
            'info@example.com',
            '03300000001',
            'CAUTION',
            'SCHEDULE OF DEMURRAGE CHARGES',
            'NOTICE',
            'Pay by A/c. Payee',
            '2627276',
            '15.09.2026',
            'ODISHA',
            'MALDA',
            'WB33F1743',
            '21AADCG4004G1ZD',
            '19AADCG4004G1ZY',
            'Mondal Para, Bongaon',
            '1200 BAGS',
            'CARPMAX 22/3 -3 mm(LP)- 25 KG BAG',
            '30,040.00',
            'Hamali Charge',
            'Statistical Charge',
            'Signature of the Transport Operator',
        ] as $needle) {
            $response->assertSee($needle, escape: false);
        }
    }

    public function test_the_goods_box_prints_the_customer_invoice_not_the_order(): void
    {
        $lr = $this->sampleLr(['customer_invoice_no' => 'WB2026900002', 'customer_invoice_date' => '2026-10-09']);

        $this->actingAs($this->admin())->get("/lr/{$lr->id}/print")->assertOk()
            ->assertSee('INVOICE NO -WB2026900002', false)->assertSee('INVOICE DATE - 09.10.2026', false)
            ->assertDontSee('ORDER NO')->assertDontSee('137/OD/SFF/26-27');
    }

    public function test_an_lr_from_the_register_must_be_linked_to_a_job_vehicle(): void
    {
        $admin = $this->admin();
        $count = LrRegister::count();

        // No truck: refused, nothing saved, and the form says why.
        $this->actingAs($admin)->from('/lr/create')->post('/lr/document', $this->lrPayload(['job_vehicle_id' => '']))
            ->assertRedirect('/lr/create')->assertSessionHasErrors('job_vehicle_id');
        $this->assertSame($count, LrRegister::count());
        $this->get('/lr/create')->assertOk()->assertSee('Pick the job vehicle');

        // With a truck: saved and linked.
        $vehicle = $this->freeVehicle();
        $this->post('/lr/document', $this->lrPayload(['job_vehicle_id' => $vehicle]))->assertSessionHasNoErrors();
        $lr = LrRegister::latest('id')->firstOrFail();
        $this->assertSame($vehicle, (int) $lr->job_vehicle_id);

        // Once linked, it cannot be unlinked on edit.
        $this->put("/lr/{$lr->id}", $this->lrPayload(['job_vehicle_id' => '']))->assertSessionHasErrors('job_vehicle_id');
        $this->assertSame($vehicle, (int) $lr->fresh()->job_vehicle_id);
    }

    public function test_the_copy_label_changes_with_the_requested_copy(): void
    {
        $admin = $this->admin();
        $lr = $this->sampleLr();

        $this->actingAs($admin)->get("/lr/{$lr->id}/print?copy=consignor")
            ->assertSee('CONSIGNOR / CONSIGNEE COPY', escape: false);

        $this->actingAs($admin)->get("/lr/{$lr->id}/print?copy=driver")
            ->assertSee('DRIVER COPY', escape: false);
    }

    public function test_the_pdf_downloads_as_a_real_pdf_named_after_the_lr(): void
    {
        $admin = $this->admin();
        $lr = $this->sampleLr();

        $response = $this->actingAs($admin)->get("/lr/{$lr->id}/pdf")->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringContainsString('LR 2627276.pdf', $response->headers->get('content-disposition'));

        $body = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $body);
        $this->assertStringContainsString('%%EOF', $body);
        // One page, with the letterhead logo embedded rather than linked.
        $this->assertStringContainsString('/Image', $body);
    }

    public function test_creating_an_lr_through_the_form_totals_the_charge_block(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/lr/document', [
            'job_vehicle_id' => $this->freeVehicle(),
            'billing_entity_id' => BillingEntity::where('short_code', 'SLPL')->value('id'),
            'lr_date' => '2026-09-19',
            'consignor_name' => 'GREENFIELD FEEDS PVT LTD. ODISHA',
            'consignee_name' => 'GREENFIELD FEEDS PVT LTD ODISHA-WEST BENGAL',
            'from_place' => 'ODISHA',
            'to_place' => 'MALDA',
            'vehicle_no' => 'WB33F1744',
            'weight_unit' => 'KGS',
            'risk_type' => 'owner',
            'freight_terms' => 'to_pay',
            'freight' => 45000,
            'hamali_charge' => 1200,
            'gst_charge' => 2310,
        ])->assertRedirect();

        $lr = LrRegister::latest('id')->firstOrFail();

        // The total is derived, never posted.
        $this->assertEqualsWithDelta(48510.00, (float) $lr->total_charge, 0.01);
        $this->assertSame('used', $lr->status);
    }

    public function test_saving_an_lr_against_a_vehicle_stamps_the_number_onto_the_job(): void
    {
        $admin = $this->admin();
        $vehicle = JobVehicle::firstOrFail();

        $this->actingAs($admin)->post('/lr/document', [
            'billing_entity_id' => BillingEntity::where('short_code', 'SLPL')->value('id'),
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
        ])->assertRedirect();

        $lr = LrRegister::latest('id')->firstOrFail();
        $this->assertSame($lr->lr_no, $vehicle->fresh()->lr_no);
    }

    /** The fields every LR posted in these tests needs. */
    /** A truck of its own on a road job: an LR from the register must be linked to one, and one truck carries one LR. */
    private function freeVehicle(): int
    {
        return JobVehicle::create([
            'job_id' => \App\Models\Job::where('operation_type', 'road')->value('id'),
            'vehicle_no' => 'WB' . random_int(10, 99) . 'T' . random_int(1000, 9999),
        ])->id;
    }

    private function lrPayload(array $overrides = []): array
    {
        return $overrides + [
            'job_vehicle_id' => $this->freeVehicle(),
            'billing_entity_id' => BillingEntity::where('short_code', 'SLPL')->value('id'),
            'lr_date' => '2026-09-19',
            'consignor_name' => 'Someone Else',
            'consignee_name' => 'Another Party',
            'from_place' => 'A',
            'to_place' => 'B',
            'vehicle_no' => 'WB01AA1111',
            'weight_unit' => 'KGS',
            'risk_type' => 'owner',
            'freight_terms' => 'to_pay',
        ];
    }

    public function test_the_lr_number_is_issued_automatically_as_the_year_and_a_seven_digit_running_number(): void
    {
        $admin = $this->admin();
        $this->sampleLr(); // an old hand-typed number, 2627276, stays as it is
        $before = LrRegister::max('id');

        // A number posted from the form is ignored: nobody can type one.
        $this->actingAs($admin)->post('/lr/document', $this->lrPayload(['lr_no' => '2627276']))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/lr/document', $this->lrPayload(['vehicle_no' => 'WB01AA2222']))->assertSessionHasNoErrors();

        $numbers = LrRegister::where('id', '>', $before)->orderBy('id')->pluck('lr_no')->all();

        $this->assertSame(['26270000001', '26270000002'], $numbers);
        $this->assertSame(1, LrRegister::where('lr_no', '2627276')->count());
    }

    public function test_the_new_lr_form_shows_the_number_it_will_get_without_using_it_up(): void
    {
        $admin = $this->admin();
        \App\Models\FinancialYear::firstOrCreate(['short_label' => '27-28'], [
            'label' => '2027-2028', 'starts_on' => '2027-04-01', 'ends_on' => '2028-03-31',
        ]);
        $year = preg_replace('/\D/', '', \App\Models\FinancialYear::where('is_current', true)->value('short_label'));

        // Opening the form twice shows the same number: nothing is reserved until save.
        $this->actingAs($admin)->get('/lr/create')->assertOk()->assertViewHas('nextLrNo', "{$year}0000001");
        $this->actingAs($admin)->get('/lr/create')->assertOk()->assertSee("{$year}0000001");

        $this->actingAs($admin)->post('/lr/document', $this->lrPayload(['lr_date' => now()->toDateString()]))->assertSessionHasNoErrors();
        $this->assertSame(1, LrRegister::where('lr_no', "{$year}0000001")->count());
        $this->actingAs($admin)->get('/lr/create')->assertViewHas('nextLrNo', "{$year}0000002");

        // Moving the date into the next financial year shows that year's number.
        $this->actingAs($admin)->getJson('/lr/next-number?date=2027-04-02')->assertOk()->assertJson(['lr_no' => '27280000001']);
    }

    public function test_the_lr_series_starts_again_each_financial_year(): void
    {
        $admin = $this->admin();
        \App\Models\FinancialYear::firstOrCreate(['short_label' => '27-28'], [
            'label' => '2027-2028', 'starts_on' => '2027-04-01', 'ends_on' => '2028-03-31',
        ]);
        $before = LrRegister::max('id');

        $this->actingAs($admin)->post('/lr/document', $this->lrPayload(['lr_date' => '2026-09-19']))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/lr/document', $this->lrPayload(['lr_date' => '2027-04-02']))->assertSessionHasNoErrors();

        $this->assertSame(['26270000001', '27280000001'], LrRegister::where('id', '>', $before)->orderBy('id')->pluck('lr_no')->all());
    }

    public function test_editing_an_lr_keeps_its_number(): void
    {
        $this->actingAs($this->admin())->post('/lr/document', $this->lrPayload());
        $lr = LrRegister::latest('id')->firstOrFail();

        // Only an admin may correct the number (next test); from anyone else a posted number is ignored.
        $operations = User::where('email', 'road.admin@example.com')->firstOrFail();
        $operations->forceFill(['must_change_password' => false])->save();
        $this->actingAs($operations)->put("/lr/{$lr->id}", $this->lrPayload(['to_place' => 'SILIGURI', 'lr_no' => '999', 'job_vehicle_id' => $lr->job_vehicle_id]))->assertSessionHasNoErrors();

        $this->assertSame('26270000001', $lr->fresh()->lr_no);
        $this->assertSame('SILIGURI', $lr->fresh()->to_place);
    }

    public function test_an_admin_can_correct_the_lr_number_to_an_unused_one(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/lr/document', $this->lrPayload());
        $lr = LrRegister::latest('id')->firstOrFail();

        $this->actingAs($admin)->put("/lr/{$lr->id}", $this->lrPayload(['lr_no' => '999', 'job_vehicle_id' => $lr->job_vehicle_id]))->assertSessionHasNoErrors();
        $this->assertSame('999', $lr->fresh()->lr_no);
    }

    /**
     * The register's truck list holds open jobs only; an LR whose job has since been billed must still show its own
     * truck as picked, or the required field is blank and saving forces a link to some other job's truck.
     */
    public function test_editing_an_lr_on_a_billed_job_keeps_its_own_truck_selected(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/lr/document', $this->lrPayload());
        $lr = LrRegister::latest('id')->firstOrFail();
        $vehicle = $lr->jobVehicle;
        $vehicle->job->forceFill(['status' => 'billed'])->save();

        $html = $this->actingAs($admin)->get("/lr/{$lr->id}/edit")->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<option value="' . $vehicle->id . '"\s+selected/', $html);
    }

    public function test_the_customer_references_are_kept_on_the_lr(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/lr/document', $this->lrPayload([
            'lr_type' => 'C1', 'bid_lot' => '1ST', 'trip_no' => 'T8232480', 'so_sto_no' => '2033823300, 2033823301',
            'billing_document_no' => '9051234567', 'delivery_number' => '8012345678', 'shipment_no' => '7012345678',
            'customer_invoice_no' => 'CUS/2526/1182', 'customer_invoice_date' => '2026-09-18',
            'indent_date' => '2026-09-17', 'drop_point' => '2nd point', 'contact_details' => 'Mr Das 9830000000',
        ]))->assertSessionHasNoErrors();

        $lr = LrRegister::latest('id')->firstOrFail();
        $this->assertSame('C1', $lr->lr_type);
        $this->assertSame('T8232480', $lr->trip_no);
        $this->assertSame('2033823300, 2033823301', $lr->so_sto_no);
        $this->assertSame('2026-09-17', $lr->indent_date->toDateString());
        $this->assertSame('2nd point', $lr->drop_point);

        $this->actingAs($admin)->post('/lr/document', $this->lrPayload(['indent_date' => '2026-09-25']))->assertSessionHasErrors('indent_date');
    }

    /** The sheet's own figures: ₹23,500 freight, 80% advance, individual PAN (1% TDS), 11.5 MT against a ₹2,000 bid rate. */
    public function test_the_transporter_money_is_worked_out_on_save(): void
    {
        $admin = $this->admin();
        $transporter = \App\Models\Vendor::create(['code' => 'TST-MD', 'name' => 'SAMPLE ROAD LINES', 'pan' => 'ABCPD1234E', 'is_transporter' => true, 'is_active' => true]);

        // The LR itself carries the truck and the weight; the money is entered on the LR's payment page.
        $this->actingAs($admin)->post('/lr/document', $this->lrPayload([
            'transporter_id' => $transporter->id, 'actual_weight' => 11.5, 'weight_unit' => 'MTS',
        ]))->assertSessionHasNoErrors();
        $lr = LrRegister::latest('id')->firstOrFail();

        $this->actingAs($admin)->put(route('jobs.lr-payment.update', [$lr->jobVehicle->job_id, $lr]), [
            'transporter_id' => $transporter->id, 'trip_freight' => 23500, 'advance_percent' => 80, 'advance_paid' => 18565,
            'debit_amount' => 364, 'debit_remarks' => 'Kraft paper', 'bid_rate_per_mt' => 2000,
        ])->assertSessionHasNoErrors();

        $lr->refresh();
        $this->assertEqualsWithDelta(1.0, (float) $lr->tds_percent, 0.001);
        $this->assertEqualsWithDelta(235, (float) $lr->tds_amount, 0.01);
        $this->assertEqualsWithDelta(18565, (float) $lr->advance_payable, 0.01);          // 23,500 × 80% − 235
        $this->assertEqualsWithDelta(4336, (float) $lr->balance_payable, 0.01);           // 23,500 − 18,565 − 364 − 235
        $this->assertEqualsWithDelta(2043.48, (float) $lr->booking_rate_per_mt, 0.01);    // 23,500 ÷ 11.5
        $this->assertEqualsWithDelta(-43.48, (float) $lr->bid_difference_per_mt, 0.01);
        $this->assertEqualsWithDelta(-500.02, (float) $lr->bid_gain_loss, 0.01);          // a loss on this trip
    }

    public function test_tds_follows_the_declaration_and_the_pan(): void
    {
        $lr = new LrRegister(['trip_freight' => 10000]);

        $lr->transporter_id = \App\Models\Vendor::create(['code' => 'TST-CO', 'name' => 'Company Transport', 'pan' => 'ABCCD1234E', 'is_transporter' => true, 'is_active' => true])->id;
        $this->assertSame(2.0, $lr->tdsRate(), 'a company or firm pays 2%');

        $lr->tds_declaration_received = true;
        $this->assertSame(0.0, $lr->tdsRate(), 'no TDS once the 194C(6) declaration is received');

        $lr->tds_declaration_received = false;
        $lr->transporter_id = \App\Models\Vendor::create(['code' => 'TST-NP', 'name' => 'No PAN Transport', 'is_transporter' => true, 'is_active' => true])->id;
        $lr->unsetRelation('transporter');
        $this->assertSame(20.0, $lr->tdsRate(), 'no PAN at all: 20% (206AA)');
    }

    public function test_the_range_issue_of_lr_numbers_is_gone(): void
    {
        $before = LrRegister::count();

        $this->actingAs($this->admin())->post('/lr', ['from_serial' => 1, 'to_serial' => 5])->assertStatus(405);
        $this->assertSame($before, LrRegister::count());
    }

    public function test_charged_weight_converts_to_quintals_for_the_demurrage_clause(): void
    {
        // Demurrage is struck per quintal, so 30,040 kg is 300.4 Qtl.
        $this->assertEqualsWithDelta(300.4, $this->sampleLr()->chargedWeightQuintals(), 0.01);

        $inTonnes = $this->sampleLr([
            'lr_no' => '2627290', 'charged_weight' => 30.04, 'weight_unit' => 'MTS',
        ]);

        $this->assertEqualsWithDelta(300.4, $inTonnes->chargedWeightQuintals(), 0.01);
    }

    public function test_a_cancelled_lr_cannot_be_edited(): void
    {
        $admin = $this->admin();
        $lr = $this->sampleLr(['status' => 'cancelled']);

        $this->actingAs($admin)->get("/lr/{$lr->id}/edit")->assertForbidden();
    }

    public function test_operation_cannot_cancel_an_lr_without_a_reason(): void
    {
        $admin = $this->admin();
        $lr = $this->sampleLr(['status' => 'issued']);

        $this->actingAs($admin)
            ->patch("/lr/{$lr->id}/cancel", ['remarks' => ''])
            ->assertSessionHasErrors('remarks');

        $this->assertNotSame('cancelled', $lr->fresh()->status);
    }

    // ------------------------------------------------------------ party picker

    public function test_the_form_offers_customers_and_parties_with_autofill_data(): void
    {
        $response = $this->actingAs($this->admin())->get('/lr/create')->assertOk();

        $response->assertSee('Customers', escape: false);
        $response->assertSee('Other parties', escape: false);
        // Each option carries what the picker copies into the printed fields.
        $response->assertSee('data-gstin="21AADCG4004G1ZD"', escape: false);
        $response->assertSee('data-name="GREENFIELD FEEDS PVT LTD. ODISHA"', escape: false);
    }

    public function test_a_party_can_be_added_from_the_lr_screen(): void
    {
        $response = $this->actingAs($this->admin())->postJson('/parties', [
            'name' => 'ACME EXPORTS PVT LTD',
            'gstin' => '27AAPFU0939F1ZV',
            'address' => '12 Park Street',
            'city' => 'Kolkata',
            'pincode' => '700016',
        ])->assertCreated();

        $response->assertJsonPath('created', true);
        $response->assertJsonPath('option.name', 'ACME EXPORTS PVT LTD');
        $response->assertJsonPath('option.gstin', '27AAPFU0939F1ZV');
        $response->assertJsonPath('option.address', '12 Park Street, Kolkata, 700016');

        $this->assertDatabaseHas('consignees', ['name' => 'ACME EXPORTS PVT LTD']);
    }

    public function test_adding_a_party_that_already_exists_selects_it_instead_of_duplicating(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->postJson('/parties', ['name' => 'ACME EXPORTS PVT LTD'])->assertCreated();

        // The same name in a different case must not create a second row.
        $this->actingAs($admin)
            ->postJson('/parties', ['name' => 'acme exports pvt ltd'])
            ->assertOk()
            ->assertJsonPath('created', false);

        $this->assertSame(1, Consignee::where('name', 'ACME EXPORTS PVT LTD')->count());
    }

    public function test_a_party_needs_a_name(): void
    {
        $this->actingAs($this->admin())
            ->postJson('/parties', ['name' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors('name');
    }

    public function test_the_composed_address_does_not_repeat_a_town_already_in_it(): void
    {
        $party = Consignee::create([
            'name' => 'Repeat Test Ltd',
            'address' => 'WARE HOUSE NO.15, NARYANPUR, MALDA, WB-732141',
            'city' => 'Malda',
            'is_active' => true,
        ]);

        // Malda already appears in the address, so it is not appended again.
        $this->assertSame('WARE HOUSE NO.15, NARYANPUR, MALDA, WB-732141', $party->postalAddress());
    }

    public function test_a_selected_party_is_stored_as_typed_text_on_the_lr(): void
    {
        $admin = $this->admin();
        $party = Consignee::where('gstin', '21AADCG4004G1ZD')->firstOrFail();

        $this->actingAs($admin)->post('/lr/document', [
            'job_vehicle_id' => $this->freeVehicle(),
            'billing_entity_id' => BillingEntity::where('short_code', 'SLPL')->value('id'),
            'lr_date' => '2026-09-19',
            'consignor_name' => $party->name,
            'consignor_gstin' => $party->gstin,
            'consignor_address' => $party->postalAddress(),
            'consignee_name' => 'Some Receiver',
            'from_place' => 'ODISHA',
            'to_place' => 'MALDA',
            'vehicle_no' => 'WB33F1745',
            'weight_unit' => 'KGS',
            'risk_type' => 'owner',
            'freight_terms' => 'to_pay',
        ])->assertRedirect();

        $lr = LrRegister::latest('id')->firstOrFail();

        // The document freezes what was printed rather than pointing at a
        // master row that could later be edited.
        $this->assertSame($party->name, $lr->consignor_name);
        $this->assertSame($party->gstin, $lr->consignor_gstin);
    }

    public function test_only_the_admin_may_cancel_an_lr_in_use_and_it_comes_off_its_vehicle(): void
    {
        $vehicle = JobVehicle::firstOrFail();
        $lr = $this->sampleLr(['status' => 'used', 'job_id' => $vehicle->job_id, 'job_vehicle_id' => $vehicle->id, 'vehicle_no' => $vehicle->vehicle_no]);
        $vehicle->update(['lr_no' => $lr->lr_no, 'lr_date' => $lr->lr_date]);

        // Someone else with the Finalise right sees no button, and is refused.
        $finance = User::whereHas('role', fn ($q) => $q->where('slug', 'finance'))->firstOrFail();
        $finance->forceFill(['must_change_password' => false])->save();
        $this->actingAs($finance)->get('/lr')->assertOk()->assertDontSee('data-bs-target="#cancel-' . $lr->id . '"', false);
        $this->actingAs($finance)->patch("/lr/{$lr->id}/cancel", ['remarks' => 'Raised on the wrong truck'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'only be cancelled by the Admin'));
        $this->assertSame('used', $lr->fresh()->status);

        // The Admin sees it, and must give a proper reason.
        $admin = $this->admin();
        $this->actingAs($admin)->get('/lr')->assertSee('data-bs-target="#cancel-' . $lr->id . '"', false)->assertSee('This LR is in use');
        $this->actingAs($admin)->patch("/lr/{$lr->id}/cancel", ['remarks' => 'Wrong'])->assertSessionHas('error');
        $this->assertSame('used', $lr->fresh()->status);

        $this->actingAs($admin)->patch("/lr/{$lr->id}/cancel", ['remarks' => 'Raised on the wrong truck'])->assertSessionHas('success');
        $lr->refresh();
        $this->assertSame('cancelled', $lr->status);
        $this->assertNull($lr->job_vehicle_id);
        $this->assertStringContainsString('Cancelled while in use by ' . $admin->name, $lr->remarks);
        $this->assertStringContainsString('vehicle ' . $vehicle->vehicle_no, $lr->remarks);
        $this->assertNull($vehicle->fresh()->lr_no);
    }

    public function test_an_lr_with_expenses_booked_against_it_cannot_be_cancelled_until_they_are_gone(): void
    {
        $lr = $this->sampleLr(['status' => 'issued']);
        $expense = \App\Models\ExpenseEntry::create([
            'job_id' => \App\Models\Job::value('id'), 'lr_register_id' => $lr->id, 'lr_charge' => 'trip_freight', 'narration_text' => 'Trip freight',
            'quantity' => 1, 'rate' => 18000, 'basic_amount' => 18000, 'total_amount' => 18000, 'total_amount_inr' => 18000,
            'exchange_rate' => 1, 'status' => 'draft',
        ]);

        $this->actingAs($this->admin())->get('/lr')->assertSee('data-bs-target="#cancel-' . $lr->id . '"', false);
        $this->actingAs($this->admin())->patch("/lr/{$lr->id}/cancel", ['remarks' => 'Wrong number'])
            ->assertSessionHas('error', fn ($message) => str_contains($message, '1 expense booked against it'));
        $this->assertSame('issued', $lr->fresh()->status);

        // Once the expense is gone the number can be voided.
        $expense->delete();
        $this->actingAs($this->admin())->patch("/lr/{$lr->id}/cancel", ['remarks' => 'Wrong number'])
            ->assertSessionHas('success');
        $this->assertSame('cancelled', $lr->fresh()->status);
    }
}
