<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('sso_sub')->nullable()->unique()->after('id');
            $table->string('avatar')->nullable()->after('email');
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();
            $table->timestamp('registered_as_player_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['sso_sub']);
            $table->dropColumn(['sso_sub', 'avatar', 'registered_as_player_at']);
        });
    }
};
