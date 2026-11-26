<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ward_id')->constrained()->cascadeOnDelete();
            $table->string('category'); // pothole, garbage, waterlogging, streetlight, drainage, footpath, other
            $table->string('title');
            $table->text('description');
            $table->string('photo_path')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('location_text'); // area / landmark, required
            $table->string('status')->default('pending_review'); // pending_review, ai_verified, acknowledged, in_progress, resolved, rejected, flagged
            $table->unsignedTinyInteger('severity')->nullable(); // 1-5
            $table->text('ai_summary')->nullable();
            $table->text('grievance_text')->nullable();
            $table->unsignedInteger('confirmations_count')->default(0);
            $table->boolean('community_verified')->default(false);
            $table->dateTime('reported_at');
            $table->dateTime('resolved_at')->nullable();
            $table->unsignedInteger('days_open')->default(0); // cached; Issue::days_open accessor computes live
            $table->boolean('is_sample')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issues');
    }
};
