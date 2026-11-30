<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What overseas agents and co-loaders owe the company and what the company owes them, entry by entry. A debit is an amount due FROM the
        // agent (freight or charges billed to them, or a payment the company made to them); a credit is an amount the company owes THEM (their
        // charges, their profit share) or a payment received from them. Balance = debits - credits.
        Schema::create('agent_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $table->foreignId('job_id')->nullable()->constrained('jobs')->nullOnDelete();
            $table->date('entry_date');
            $table->enum('direction', ['debit', 'credit']);
            $table->string('category', 30);
            $table->foreignId('currency_id')->constrained('currencies');
            $table->decimal('amount', 18, 4);
            $table->decimal('exchange_rate', 18, 6)->default(1);
            $table->decimal('amount_inr', 18, 4);
            $table->string('reference', 100)->nullable();
            $table->text('narration')->nullable();
            $table->foreignId('reversal_of_id')->nullable()->constrained('agent_ledger_entries')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['agent_id', 'entry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_ledger_entries');
    }
};
