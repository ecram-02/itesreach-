<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Remove the retired shared-mailbox settings. The system mailbox now has
     * its own credentials, and personal identities always use their owner's.
     */
    public function up(): void
    {
        DB::table('application_settings')->whereIn('key', [
            'mail.smtp_username',
            'mail.smtp_password',
            'mail.imap_username',
            'mail.imap_password',
        ])->delete();
    }

    public function down(): void
    {
        // Retired values are intentionally not restored.
    }
};
