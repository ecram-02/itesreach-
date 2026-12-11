<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('from_name');
            $table->string('reply_to')->nullable();
            $table->string('smtp_host');
            $table->unsignedSmallInteger('smtp_port')->default(587);
            $table->string('smtp_encryption', 20)->default('tls');
            $table->string('smtp_username');
            $table->text('smtp_password');
            $table->string('imap_host');
            $table->unsignedSmallInteger('imap_port')->default(993);
            $table->string('imap_encryption', 20)->default('ssl');
            $table->string('imap_username');
            $table->text('imap_password');
            $table->string('imap_folder')->default('INBOX');
            $table->unsignedInteger('daily_limit')->default(500);
            $table->unsignedSmallInteger('per_minute_limit')->default(30);
            $table->unsignedTinyInteger('max_concurrency')->default(1);
            $table->boolean('is_active')->default(true)->index();
            $table->boolean('is_default')->default(false)->index();
            $table->timestamp('last_smtp_tested_at')->nullable();
            $table->string('smtp_status', 30)->nullable();
            $table->text('smtp_error')->nullable();
            $table->timestamp('last_imap_synced_at')->nullable();
            $table->string('imap_status', 30)->nullable();
            $table->text('imap_error')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_accounts');
    }
};
