<?php

use Database\Seeders\NotificationTemplateSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Adds the "Draft invoice for checking" email (invoice.draft) to Master data > Email templates, so a draft invoice can be
 * sent to the customer before it is issued. The seeder only creates templates that are missing and leaves the wording and
 * settings of existing ones alone, so running it here is safe.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new NotificationTemplateSeeder())->run();
    }

    public function down(): void
    {
        \App\Models\NotificationTemplate::where('key', 'invoice.draft')->delete();
    }
};
