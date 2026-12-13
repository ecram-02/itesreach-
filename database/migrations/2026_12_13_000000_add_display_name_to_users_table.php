<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('display_name', 120)->nullable()->after('name');
        });

        DB::table('users')
            ->whereNull('display_name')
            ->update(['display_name' => DB::raw('name')]);

        DB::table('users')
            ->whereNotNull('display_name')
            ->orderBy('id')
            ->chunkById(200, function ($users): void {
                foreach ($users as $user) {
                    DB::table('email_accounts')
                        ->where('user_id', $user->id)
                        ->update(['from_name' => $user->display_name]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('display_name');
        });
    }
};
