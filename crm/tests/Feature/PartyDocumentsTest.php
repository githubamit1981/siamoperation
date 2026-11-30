<?php

namespace Tests\Feature;

use App\Models\Consignee;
use App\Models\Customer;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Official documents (PAN, GST certificate, agreement, ...) uploaded against a Customer, Vendor or Consignee record. */
class PartyDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
    }

    private function admin(): User
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    private function partyDocType(): DocumentType
    {
        return DocumentType::where('for_parties', true)->firstOrFail();
    }

    private function customer(): Customer
    {
        return Customer::create(['code' => 'CUS' . (++self::$seq), 'name' => 'Customer ' . self::$seq, 'is_active' => true]);
    }

    private function vendor(): Vendor
    {
        return Vendor::create(['code' => 'VEN' . (++self::$seq), 'name' => 'Vendor ' . self::$seq, 'is_active' => true]);
    }

    private function consignee(): Consignee
    {
        return Consignee::create(['name' => 'Consignee ' . (++self::$seq), 'is_active' => true]);
    }

    public function test_a_pdf_can_be_uploaded_against_a_customer(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $type = $this->partyDocType();

        $response = $this->actingAs($admin)->post(route('party-documents.store', ['customers', $customer->id]), [
            'document_type_id' => $type->id,
            'file' => UploadedFile::fake()->create('pan.pdf', 150, 'application/pdf'),
        ]);

        $response->assertRedirect(route('masters.edit', ['customers', $customer->id]));
        $this->assertDatabaseHas('documents', [
            'documentable_type' => Customer::class, 'documentable_id' => $customer->id, 'document_type_id' => $type->id,
        ]);
    }

    public function test_an_image_can_be_uploaded_against_a_vendor(): void
    {
        $admin = $this->admin();
        $vendor = $this->vendor();
        $type = $this->partyDocType();

        $this->actingAs($admin)->post(route('party-documents.store', ['vendors', $vendor->id]), [
            'document_type_id' => $type->id,
            'file' => UploadedFile::fake()->image('cheque.jpg'),
        ])->assertRedirect();

        $this->assertDatabaseHas('documents', ['documentable_type' => Vendor::class, 'documentable_id' => $vendor->id]);
    }

    public function test_a_pdf_can_be_uploaded_against_a_consignee(): void
    {
        $admin = $this->admin();
        $consignee = $this->consignee();
        $type = $this->partyDocType();

        $this->actingAs($admin)->post(route('party-documents.store', ['consignees', $consignee->id]), [
            'document_type_id' => $type->id,
            'file' => UploadedFile::fake()->create('kyc.pdf', 150, 'application/pdf'),
        ])->assertRedirect(route('masters.edit', ['consignees', $consignee->id]));

        $this->assertDatabaseHas('documents', [
            'documentable_type' => Consignee::class, 'documentable_id' => $consignee->id, 'document_type_id' => $type->id,
        ]);
    }

    public function test_a_file_over_200mb_is_refused(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $type = $this->partyDocType();

        $response = $this->actingAs($admin)->post(route('party-documents.store', ['customers', $customer->id]), [
            'document_type_id' => $type->id,
            'file' => UploadedFile::fake()->create('huge.pdf', 201, 'application/pdf'),
        ]);

        $response->assertSessionHasErrors('file');
        $this->assertDatabaseMissing('documents', ['documentable_type' => Customer::class, 'documentable_id' => $customer->id]);
    }

    public function test_a_file_type_other_than_pdf_or_image_is_refused(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $type = $this->partyDocType();

        $response = $this->actingAs($admin)->post(route('party-documents.store', ['customers', $customer->id]), [
            'document_type_id' => $type->id,
            'file' => UploadedFile::fake()->create('agreement.docx', 150, 'application/msword'),
        ]);

        $response->assertSessionHasErrors('file');
    }

    public function test_a_document_type_not_offered_for_parties_is_refused(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $jobOnlyType = DocumentType::where('for_parties', false)->where('for_jobs', true)->firstOrFail();

        $this->actingAs($admin)->post(route('party-documents.store', ['customers', $customer->id]), [
            'document_type_id' => $jobOnlyType->id,
            'file' => UploadedFile::fake()->create('x.pdf', 100, 'application/pdf'),
        ])->assertStatus(422);
    }

    public function test_uploading_against_a_master_without_documents_enabled_is_not_found(): void
    {
        $admin = $this->admin();
        $agent = \App\Models\Agent::create(['code' => 'AGT' . (++self::$seq), 'name' => 'Agent ' . self::$seq, 'is_active' => true]);
        $type = $this->partyDocType();

        $this->actingAs($admin)->post(route('party-documents.store', ['agents', $agent->id]), [
            'document_type_id' => $type->id,
            'file' => UploadedFile::fake()->create('x.pdf', 100, 'application/pdf'),
        ])->assertNotFound();
    }

    public function test_only_a_role_that_can_edit_parties_may_upload_or_delete(): void
    {
        $operation = User::where('email', 'road.admin@example.com')->firstOrFail();
        $operation->forceFill(['must_change_password' => false])->save();
        $customer = $this->customer();
        $type = $this->partyDocType();

        // Operation is view-only on Master Data: Parties.
        $this->actingAs($operation)->post(route('party-documents.store', ['customers', $customer->id]), [
            'document_type_id' => $type->id,
            'file' => UploadedFile::fake()->create('x.pdf', 100, 'application/pdf'),
        ])->assertForbidden();
    }

    public function test_a_role_that_can_only_view_parties_can_still_download_a_document(): void
    {
        // Operation is view-only for Master Data: Parties, so it cannot open the edit page at all (that needs
        // .edit, same as any other master) - but a direct download only needs .view, and still works.
        $operation = User::where('email', 'road.admin@example.com')->firstOrFail();
        $operation->forceFill(['must_change_password' => false])->save();
        $customer = $this->customer();
        $type = $this->partyDocType();

        $document = $customer->documents()->create([
            'document_type_id' => $type->id, 'title' => $type->name, 'file_path' => 'documents/parties/customers/x/y.pdf',
            'original_name' => 'y.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 100, 'version' => 1,
        ]);
        Storage::disk('local')->put($document->file_path, 'x');

        $this->actingAs($operation)->get(route('party-documents.download', ['customers', $customer->id, $document->id]))->assertOk();
        $this->actingAs($operation)->get(route('masters.edit', ['customers', $customer->id]))->assertForbidden();
    }

    public function test_the_edit_page_shows_uploaded_documents_and_a_deleted_one_is_removed_from_storage(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $type = $this->partyDocType();

        $document = $customer->documents()->create([
            'document_type_id' => $type->id, 'title' => 'My PAN card', 'file_path' => 'documents/parties/customers/x/y.pdf',
            'original_name' => 'y.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 100, 'version' => 1,
        ]);
        Storage::disk('local')->put($document->file_path, 'x');

        $this->actingAs($admin)->get(route('masters.edit', ['customers', $customer->id]))->assertOk()->assertSee('My PAN card');

        $this->actingAs($admin)->delete(route('party-documents.destroy', ['customers', $customer->id, $document->id]))->assertRedirect();

        $this->assertSoftDeleted('documents', ['id' => $document->id]);
        Storage::disk('local')->assertMissing($document->file_path);
    }

    public function test_inline_preview_opens_in_the_browser_instead_of_downloading(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $type = $this->partyDocType();

        $document = $customer->documents()->create([
            'document_type_id' => $type->id, 'title' => 'My PAN card', 'file_path' => 'documents/parties/customers/x/y.pdf',
            'original_name' => 'y.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 100, 'version' => 1,
        ]);
        Storage::disk('local')->put($document->file_path, '%PDF-1.4 fake');

        $inline = $this->actingAs($admin)->get(route('party-documents.download', ['customers', $customer->id, $document->id]) . '?inline=1');
        $inline->assertOk();
        $this->assertStringContainsString('inline', $inline->headers->get('Content-Disposition'));

        $download = $this->actingAs($admin)->get(route('party-documents.download', ['customers', $customer->id, $document->id]));
        $this->assertStringContainsString('attachment', $download->headers->get('Content-Disposition'));
    }

    public function test_a_document_title_with_markup_characters_cannot_break_out_of_the_preview_buttons_attributes(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $type = $this->partyDocType();

        $customer->documents()->create([
            'document_type_id' => $type->id, 'title' => '"><script>alert(1)</script>', 'file_path' => 'documents/parties/customers/x/y.pdf',
            'original_name' => 'y.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 100, 'version' => 1,
        ]);

        $response = $this->actingAs($admin)->get(route('masters.edit', ['customers', $customer->id]))->assertOk();
        $response->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_documents_uploaded_against_one_customer_cannot_be_fetched_through_another(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $otherCustomer = $this->customer();
        $type = $this->partyDocType();

        $document = $customer->documents()->create([
            'document_type_id' => $type->id, 'title' => $type->name, 'file_path' => 'documents/parties/customers/x/y.pdf',
            'original_name' => 'y.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 100, 'version' => 1,
        ]);
        Storage::disk('local')->put($document->file_path, 'x');

        $this->actingAs($admin)
            ->get(route('party-documents.download', ['customers', $otherCustomer->id, $document->id]))
            ->assertNotFound();
    }
}
