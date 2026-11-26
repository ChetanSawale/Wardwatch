<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wards', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // e.g. "K-East"
            $table->string('code')->unique(); // e.g. "K/E"
            $table->string('area_name'); // e.g. "Andheri East"
            $table->unsignedInteger('open_issues_count')->default(0);
            $table->decimal('avg_resolution_days', 5, 2)->nullable();
            $table->decimal('resolution_rate', 5, 2)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wards');
    }
};
