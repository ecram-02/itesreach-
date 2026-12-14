<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Keep any historical person name by moving it into the company name
        // before the old person-name columns are removed.
        DB::table('contacts')
            ->where(fn ($query) => $query->whereNull('company')->orWhere('company', ''))
            ->chunkById(500, function ($contacts): void {
                foreach ($contacts as $contact) {
                    $name = trim(implode(' ', array_filter([
                        $contact->first_name ?? null,
                        $contact->last_name ?? null,
                    ])));

                    if ($name !== '') {
                        DB::table('contacts')->where('id', $contact->id)->update(['company' => $name]);
                    }
                }
            });

        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn(['first_name', 'last_name']);
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->string('first_name')->nullable()->after('id');
            $table->string('last_name')->nullable()->after('first_name');
        });

        DB::table('contacts')->update(['first_name' => DB::raw('company')]);
    }
};
