<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('microwaves', function (Blueprint $table) {
            $table->enum('role', ['main', 'diversity'])->nullable()->after('status');
        });

        Schema::create('raus', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('microwave_id')->constrained('microwaves')->cascadeOnDelete();
            $table->string('identifier', 20);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('raus');

        Schema::table('microwaves', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};
