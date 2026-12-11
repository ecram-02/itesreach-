<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->foreignId('created_by_id')
                ->nullable()
                ->after('owner_id')
                ->constrained('users')
                ->nullOnDelete();
        });

        // Existing campaigns were created by their current owner before this
        // column existed. Keep the historical author visible after deployment.
        DB::table('campaigns')
            ->whereNull('created_by_id')
            ->update(['created_by_id' => DB::raw('owner_id')]);
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by_id');
        });
    }
};
