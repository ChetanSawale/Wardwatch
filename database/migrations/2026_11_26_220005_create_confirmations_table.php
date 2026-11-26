<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('confirmations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $table->string('session_key');
            $table->timestamps();

            $table->unique(['issue_id', 'session_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('confirmations');
    }
};
