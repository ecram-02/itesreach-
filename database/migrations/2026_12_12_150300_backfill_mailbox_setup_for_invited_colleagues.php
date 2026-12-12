<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Invited colleagues who accepted before mailbox onboarding existed should
     * also be asked to connect their mailbox on their next visit.
     */
    public function up(): void
    {
        $userIds = DB::table('user_invitations')
            ->whereNotNull('accepted_at')
            ->pluck('user_id')
            ->unique();

        foreach ($userIds as $userId) {
            $isAdministrator = DB::table('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('model_has_roles.model_id', $userId)
                ->where('model_has_roles.model_type', 'App\\Models\\User')
                ->where('roles.name', 'System Administrator')
                ->exists();

            if ($isAdministrator) {
                continue;
            }

            $hasMailbox = DB::table('email_accounts')
                ->where('user_id', $userId)
                ->where('is_active', true)
                ->exists();

            if (! $hasMailbox) {
                DB::table('users')
                    ->where('id', $userId)
                    ->update(['mailbox_setup_required' => true]);
            }
        }
    }

    public function down(): void
    {
        // The flag is harmless state; keep it when rolling back.
    }
};
