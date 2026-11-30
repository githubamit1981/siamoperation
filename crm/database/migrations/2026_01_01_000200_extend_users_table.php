<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('role_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->foreignId('designation_id')->nullable()->after('role_id')->constrained()->nullOnDelete();
            $table->string('employee_code', 40)->nullable()->unique()->after('name');
            $table->string('phone', 30)->nullable()->after('email');
            $table->string('avatar_path')->nullable()->after('phone');
            $table->string('timezone', 64)->default('Asia/Kolkata')->after('avatar_path');
            $table->boolean('is_active')->default(true)->after('timezone');
            $table->boolean('must_change_password')->default(true)->after('is_active');
            $table->timestamp('password_changed_at')->nullable()->after('must_change_password');
            $table->unsignedTinyInteger('failed_login_attempts')->default(0)->after('password_changed_at');
            $table->timestamp('locked_until')->nullable()->after('failed_login_attempts');
            $table->timestamp('last_login_at')->nullable()->after('locked_until');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
            $table->softDeletes();
            $table->index(['is_active', 'role_id']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['role_id']);
            $table->dropForeign(['designation_id']);
            $table->dropColumn([
                'role_id', 'designation_id', 'employee_code', 'phone', 'avatar_path',
                'timezone', 'is_active', 'must_change_password', 'password_changed_at',
                'failed_login_attempts', 'locked_until', 'last_login_at', 'last_login_ip',
                'deleted_at',
            ]);
        });
    }
};
