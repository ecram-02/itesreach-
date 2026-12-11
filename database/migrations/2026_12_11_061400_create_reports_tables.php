<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_reports', function (Blueprint $table) {
            $table->id();
            $table->date('report_date')->unique();
            $table->string('timezone', 64);
            $table->json('summary');
            $table->timestamp('generated_at');
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('weekly_reports', function (Blueprint $table) {
            $table->id();
            $table->date('week_start');
            $table->timestamp('period_start_at');
            $table->timestamp('period_end_at');
            $table->unsignedTinyInteger('cutoff_day');
            $table->string('cutoff_time', 5);
            $table->string('timezone', 64);
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_current')->default(true)->index();
            $table->json('summary');
            $table->timestamp('generated_at');
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['week_start', 'version']);
        });

        Schema::create('report_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_report_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('weekly_report_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('section', 40)->index();
            $table->string('item_type', 40);
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->json('data');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['daily_report_id', 'section']);
            $table->index(['weekly_report_id', 'section']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_items');
        Schema::dropIfExists('weekly_reports');
        Schema::dropIfExists('daily_reports');
    }
};
