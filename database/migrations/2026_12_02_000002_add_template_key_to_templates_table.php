<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('templates', function (Blueprint $table) {
            $table->string('template_key')->nullable()->after('slug');
        });

        $usedKeys = [];
        foreach (DB::table('templates')->orderBy('id')->get(['id', 'slug', 'name']) as $row) {
            $baseKey = Str::slug((string) ($row->slug ?: $row->name), '_');
            $candidate = $baseKey !== '' ? $baseKey : 'template_'.$row->id;
            $suffix = 2;

            while (in_array($candidate, $usedKeys, true)) {
                $candidate = ($baseKey !== '' ? $baseKey : 'template').'_'.$suffix;
                $suffix++;
            }

            $usedKeys[] = $candidate;

            DB::table('templates')
                ->where('id', $row->id)
                ->update(['template_key' => $candidate]);
        }

        Schema::table('templates', function (Blueprint $table) {
            $table->string('template_key')->nullable(false)->unique()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('templates', function (Blueprint $table) {
            $table->dropUnique(['template_key']);
            $table->dropColumn('template_key');
        });
    }
};
