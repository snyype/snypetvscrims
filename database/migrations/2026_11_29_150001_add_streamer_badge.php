<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The Streamer badge. Nobody gets it automatically: hand it out with codes or badges:give. */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('badges')->where('slug', 'streamer')->exists()) {
            DB::table('badges')->insert([
                'slug' => 'streamer',
                'name' => 'Streamer',
                'description' => 'Streams the scrims for the community.',
                'icon' => 'streamer',
                'color' => '#9146ff',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('badges')->where('slug', 'streamer')->delete();
    }
};
