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
            $table->unsignedTinyInteger('min_players')->default(2)->after('name');
        });

        DB::table('sports')->where('name', 'Tennis')->update(['min_players' => 2]);
        DB::table('sports')->where('name', 'Padel')->update(['min_players' => 4]);
        DB::table('sports')->where('name', 'Football à 5')->update(['min_players' => 6]);
        DB::table('sports')->where('name', 'Football à 7')->update(['min_players' => 8]);
    }

    public function down(): void
    {
        Schema::table('sports', function (Blueprint $table): void {
            $table->dropColumn('min_players');
        });
    }
};
