<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            // Fixed identity of the team; the name is editable by mods / the captain.
            $table->string('side', 10)->default('red')->after('slug');
        });

        DB::table('teams')->where('slug', 'ashimpo')->update(['side' => 'red', 'color' => '#ff3b5c']);
        DB::table('teams')->where('slug', 'mercyless')->update(['side' => 'blue', 'color' => '#3b8bff']);
    }

    public function down(): void
    {
        DB::table('teams')->where('slug', 'ashimpo')->update(['color' => '#ff7a18']);
        DB::table('teams')->where('slug', 'mercyless')->update(['color' => '#22d3ff']);

        Schema::table('teams', function (Blueprint $table) {
            $table->dropColumn('side');
        });
    }
};
