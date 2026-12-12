<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->string('slug')->nullable()->unique()->after('name');
        });

        $used = [];

        DB::table('campaigns')
            ->orderBy('id')
            ->get(['id', 'name'])
            ->each(function (object $campaign) use (&$used): void {
                $base = Str::slug((string) $campaign->name) ?: 'campaign';

                if (ctype_digit($base)) {
                    $base = 'campaign-'.$base;
                }

                if ($base === 'create') {
                    $base = 'create-campaign';
                }

                $slug = $base;
                $suffix = 2;

                while (in_array($slug, $used, true)) {
                    $slug = $base.'-'.$suffix++;
                }

                $used[] = $slug;

                DB::table('campaigns')
                    ->where('id', $campaign->id)
                    ->update(['slug' => $slug]);
            });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });
    }
};
