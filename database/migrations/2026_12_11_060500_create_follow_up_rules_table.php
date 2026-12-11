<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follow_up_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->boolean('is_default')->default(false)->index();
            $table->boolean('use_working_days')->default(true);
            $table->unsignedTinyInteger('max_follow_ups')->default(3);
            $table->string('sending_window_start', 5)->default('08:00');
            $table->string('sending_window_end', 5)->default('17:00');
            $table->string('timezone', 64)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('follow_up_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('follow_up_rule_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('sequence');
            $table->unsignedSmallInteger('delay_days');
            $table->foreignId('email_template_id')->nullable()->constrained('email_templates')->nullOnDelete();
            $table->timestamps();

            $table->unique(['follow_up_rule_id', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_up_steps');
        Schema::dropIfExists('follow_up_rules');
    }
};
