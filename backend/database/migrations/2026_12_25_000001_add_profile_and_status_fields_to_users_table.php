<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // New address waiting for verification; `email` stays in use until then.
            $table->string('pending_email')->nullable()->after('email');
            $table->string('research_field', 255)->nullable()->after('department');
            $table->char('orcid', 19)->nullable()->after('research_field')->comment('0000-0000-0000-000X');

            // Why and until when the account has its current status.
            $table->string('status_reason', 500)->nullable()->after('status');
            $table->dateTime('suspended_until')->nullable()->after('status_reason');
            $table->dateTime('status_changed_at')->nullable()->after('suspended_until');
            $table->foreignId('status_changed_by')->nullable()->after('status_changed_at')
                ->constrained('users')->restrictOnDelete();

            $table->index(['status', 'suspended_until']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['status', 'suspended_until']);
            $table->dropConstrainedForeignId('status_changed_by');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['pending_email', 'research_field', 'orcid', 'status_reason', 'suspended_until', 'status_changed_at']);
        });
    }
};
