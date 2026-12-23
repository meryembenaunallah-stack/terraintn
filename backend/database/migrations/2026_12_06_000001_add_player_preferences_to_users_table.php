<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('default_city_id')->nullable()->constrained('cities')->nullOnDelete();
            $table->foreignId('preferred_sport_id')->nullable()->constrained('sports')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['default_city_id']);
            $table->dropForeign(['preferred_sport_id']);
            $table->dropColumn(['default_city_id', 'preferred_sport_id']);
        });
    }
};
