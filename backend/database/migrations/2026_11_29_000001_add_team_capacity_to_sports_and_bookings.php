<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sports', function (Blueprint $table): void {
            $table->unsignedTinyInteger('max_players')->default(10);
        });

        DB::table('sports')->whereIn('name', ['Padel', 'Tennis'])->update(['max_players' => 4]);
        DB::table('sports')->where('name', 'Football à 5')->update(['max_players' => 10]);
        DB::table('sports')->where('name', 'Football à 7')->update(['max_players' => 14]);

        Schema::table('bookings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('players_present')->nullable();
        });

        DB::table('bookings')
            ->where('is_open', true)
            ->whereNull('players_present')
            ->update(['players_present' => 1]);
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropColumn('players_present');
        });

        Schema::table('sports', function (Blueprint $table): void {
            $table->dropColumn('max_players');
        });
    }
};
