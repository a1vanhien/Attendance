<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->decimal('price', 15, 2)->default(0);
            $table->char('currency', 3)->default('VND');
            $table->enum('billing_period', ['monthly', 'quarterly', 'yearly', 'lifetime'])->default('yearly');
            $table->integer('duration_days')->default(365);
            $table->integer('max_members')->nullable();
            $table->integer('max_sessions_per_month')->nullable();
            $table->unsignedBigInteger('max_attempts_per_month')->nullable();
            $table->json('features_json')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
