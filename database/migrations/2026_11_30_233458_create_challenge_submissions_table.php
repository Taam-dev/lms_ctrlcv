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
        Schema::create('challenge_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('challenge_id')->constrained('challenges')->cascadeOnDelete();
            $table->string('language', 30)->default('javascript');
            $table->longText('code');
            $table->unsignedInteger('passed_count')->default(0);
            $table->unsignedInteger('total_count')->default(0);
            $table->boolean('is_passed')->default(false);
            $table->unsignedInteger('execution_time_ms')->default(0);
            $table->json('results')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'challenge_id', 'is_passed']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('challenge_submissions');
    }
};
