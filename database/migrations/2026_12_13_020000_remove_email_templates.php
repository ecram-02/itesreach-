<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('email_templates') && Schema::hasColumn('campaigns', 'email_template_id')) {
            DB::table('campaigns')
                ->whereNotNull('email_template_id')
                ->where(fn ($query) => $query->whereNull('body_html')->orWhere('body_html', ''))
                ->orderBy('id')
                ->each(function (object $campaign): void {
                    $template = DB::table('email_templates')->find($campaign->email_template_id);

                    if (! $template) {
                        return;
                    }

                    $body = (string) $template->body_html;

                    if (filled($template->signature_html)) {
                        $body .= (string) $template->signature_html;
                    }

                    DB::table('campaigns')
                        ->where('id', $campaign->id)
                        ->update(['body_html' => $body]);
                });
        }

        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('email_template_id');
        });

        Schema::table('follow_up_steps', function (Blueprint $table) {
            $table->dropConstrainedForeignId('email_template_id');
        });

        Schema::table('email_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('email_template_id');
        });

        Schema::dropIfExists('email_templates');
    }

    public function down(): void
    {
        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type', 40)->default('initial')->index();
            $table->string('subject');
            $table->longText('body_html');
            $table->longText('body_text')->nullable();
            $table->longText('signature_html')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('campaigns', function (Blueprint $table) {
            $table->foreignId('email_template_id')->nullable()->after('email_account_id')->constrained('email_templates')->nullOnDelete();
        });

        Schema::table('follow_up_steps', function (Blueprint $table) {
            $table->foreignId('email_template_id')->nullable()->after('delay_days')->constrained('email_templates')->nullOnDelete();
        });

        Schema::table('email_messages', function (Blueprint $table) {
            $table->foreignId('email_template_id')->nullable()->after('email_account_id')->constrained('email_templates')->nullOnDelete();
        });
    }
};
