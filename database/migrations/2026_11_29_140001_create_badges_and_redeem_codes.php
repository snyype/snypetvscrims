<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Badges players can hold (shown on their profile and in the lobby), and redeem codes that hand them out.
 * redeem_codes.type says what a code gives ("badge" for now), so other rewards can use the same table later.
 * Dates are datetime, not timestamp (strict MySQL rejects NOT NULL timestamps without a default).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('badges')) {
            Schema::create('badges', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 60)->unique();
                $table->string('name', 60);
                $table->string('description', 200)->nullable();
                $table->string('icon', 40);               // key of an SVG in resources/views/partials/badge-icons
                $table->string('color', 20)->default('#ff2e88');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('badge_user')) {
            Schema::create('badge_user', function (Blueprint $table) {
                $table->id();
                $table->foreignId('badge_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('source', 20)->default('code'); // code | admin | seed
                $table->dateTime('awarded_at');
                $table->timestamps();
                $table->unique(['user_id', 'badge_id']);
            });
        }

        if (! Schema::hasTable('redeem_codes')) {
            Schema::create('redeem_codes', function (Blueprint $table) {
                $table->id();
                $table->string('code', 40)->unique();     // bdg-k-xxxxxxxxxxxx
                $table->string('type', 20);               // badge (more kinds later)
                $table->foreignId('badge_id')->nullable()->constrained()->cascadeOnDelete();
                $table->json('payload')->nullable();      // for future reward types
                $table->unsignedInteger('max_uses')->default(1);
                $table->unsignedInteger('uses')->default(0);
                $table->dateTime('expires_at')->nullable();
                $table->string('note', 120)->nullable();  // who it was made for
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('redeem_code_user')) {
            Schema::create('redeem_code_user', function (Blueprint $table) {
                $table->id();
                $table->foreignId('redeem_code_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->dateTime('redeemed_at');
                $table->unique(['redeem_code_id', 'user_id']);
                $table->index(['user_id', 'redeemed_at']);
            });
        }

        // The first badge.
        if (! DB::table('badges')->where('slug', 'snype-zeno')->exists()) {
            DB::table('badges')->insert([
                'slug' => 'snype-zeno',
                'name' => 'SnYpe / Zeno',
                'description' => 'Part of the SnYpe TV / Zeno family.',
                'icon' => 'devil',
                'color' => '#ff2e55',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('redeem_code_user');
        Schema::dropIfExists('redeem_codes');
        Schema::dropIfExists('badge_user');
        Schema::dropIfExists('badges');
    }
};
