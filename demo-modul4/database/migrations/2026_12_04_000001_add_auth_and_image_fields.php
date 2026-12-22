<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable();
            $table->string('role')->default('user');
        });

        Schema::table('media', function (Blueprint $table) {
            $table->string('image_path')->nullable();
        });

        Schema::create('revoked_tokens', function (Blueprint $table) {
            $table->string('token_id', 64)->primary();
            $table->timestamp('expires_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revoked_tokens');

        Schema::table('media', function (Blueprint $table) {
            $table->dropColumn('image_path');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['password', 'role']);
        });
    }
};
