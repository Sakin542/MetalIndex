<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

use Illuminate\Support\Facades\DB;
use App\Enums\UserRole;

return new class extends Migration
{
    public function up(): void
    {
        // Platform roles. Users get them through role_user.
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 50)->unique()->comment('App\\Enums\\UserRole for system roles');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        // The system roles are part of the schema: registration and the role
        // data migration depend on them. RoleSeeder keeps their texts current.
        $now = now();
        DB::table('roles')->insert(array_map(fn (UserRole $role) => [
            'name' => $role->label(),
            'slug' => $role->value,
            'description' => $role->description(),
            'created_at' => $now,
            'updated_at' => $now,
        ], UserRole::cases()));
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
