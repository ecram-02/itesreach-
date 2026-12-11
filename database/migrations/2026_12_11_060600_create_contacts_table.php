<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name')->nullable();
            $table->string('email')->unique();
            $table->foreignId('organisation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('position')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('country', 80)->nullable();
            $table->string('category')->nullable()->index();
            $table->foreignId('assigned_officer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->string('status', 30)->default('new')->index();
            $table->string('timezone', 64)->nullable();
            $table->string('source', 50)->nullable();
            $table->timestamp('last_contacted_at')->nullable();
            $table->timestamp('last_responded_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'assigned_officer_id']);
            $table->index(['organisation_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contacts');
    }
};
