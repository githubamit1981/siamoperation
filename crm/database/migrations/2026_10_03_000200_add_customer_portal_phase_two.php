<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer portal, second round: documents staff ask the customer for, payment advices a customer sends against an
 * invoice, each customer's account manager, which emails a customer login wants, and invitations for existing customers.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A document staff need from the customer on one shipment. It shows on the customer's dashboard until they send it.
        Schema::create('customer_document_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 191);
            $table->string('note', 500)->nullable();
            $table->date('due_on')->nullable();
            $table->string('status', 20)->default('open')->index(); // open, received, cancelled
            $table->foreignId('customer_upload_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();
        });

        Schema::table('customer_uploads', function (Blueprint $table) {
            $table->foreignId('customer_document_request_id')->nullable()->after('document_type_id')->constrained()->nullOnDelete();
        });

        // "We have paid": the customer's transfer proof against an invoice, which Finance confirms by recording the receipt.
        Schema::create('payment_advices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 18, 2);
            $table->date('paid_on');
            $table->string('reference_no', 60); // UTR / cheque no
            $table->string('mode', 30)->nullable();
            $table->string('note', 500)->nullable();
            $table->string('file_path')->nullable();
            $table->string('original_name')->nullable();
            $table->string('status', 20)->default('submitted')->index(); // submitted, confirmed, rejected
            $table->string('rejection_reason', 500)->nullable();
            $table->foreignId('receipt_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->foreignId('account_manager_id')->nullable()->after('preferred_billing_entity_id')->constrained('users')->nullOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            // For a customer login: the shipment and invoice emails it has switched off (all on unless listed).
            $table->json('portal_mail_off')->nullable()->after('must_change_password');
            // When staff invited this login, and when it first set its password from the invitation.
            $table->timestamp('invited_at')->nullable()->after('portal_mail_off');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['portal_mail_off', 'invited_at']));
        Schema::table('customers', fn (Blueprint $table) => $table->dropConstrainedForeignId('account_manager_id'));
        Schema::dropIfExists('payment_advices');
        Schema::table('customer_uploads', fn (Blueprint $table) => $table->dropConstrainedForeignId('customer_document_request_id'));
        Schema::dropIfExists('customer_document_requests');
    }
};
