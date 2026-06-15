<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('contractors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('old_company_id')->nullable();
            $table->string('name');
            $table->string('logo')->nullable();
            $table->enum('units', ['metric', 'sae'])->default('metric');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('old_customer_id')->nullable();
            $table->string('name');
            $table->string('logo')->nullable();
            $table->enum('units', ['metric', 'sae'])->default('metric');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->enum('super_role', ['none', 'super-admin', 'developer'])->default('none')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contractors');
        Schema::dropIfExists('clients');
    }
};
