<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Universities, institutes, agencies and laboratories that users and projects belong to.
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug', 120)->unique();
            $table->string('organization_type', 40)->comment('App\\Enums\\OrganizationType');
            $table->string('registration_number', 100)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->char('country', 2)->comment('ISO 3166-1 alpha-2');
            $table->string('website')->nullable();
            $table->text('description')->nullable();
            $table->string('status', 20)->default('active')->comment('App\\Enums\\RecordStatus');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'organization_type']);
            $table->index('country');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizations');
    }
};
