<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_usages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month');
            $table->integer('members_count')->default(0);
            $table->integer('sessions_count')->default(0);
            $table->unsignedBigInteger('attempts_count')->default(0);
            $table->unsignedBigInteger('ai_recognitions_count')->default(0);
            $table->timestamps();

            $table->unique(['subscription_id', 'period_year', 'period_month'], 'usage_sub_period_uniq');
            $table->index(['organization_id'], 'usage_org_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_usages');
    }
};
