<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('contacts') && Schema::hasColumn('contacts', 'organisation_id')) {
            Schema::table('contacts', function (Blueprint $table) {
                $table->dropForeign(['organisation_id']);
            });

            Schema::table('contacts', function (Blueprint $table) {
                $table->dropIndex(['organisation_id', 'status']);
                $table->dropColumn('organisation_id');
            });
        }

        Schema::dropIfExists('organisations');
    }

    public function down(): void
    {
        // The organisation concept was retired. Contacts are the source of truth.
    }
};
