<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bookings', 'no_show_at')) {
            Schema::table('bookings', function (Blueprint $table): void {
                $table->timestamp('no_show_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bookings', 'no_show_at')) {
            Schema::table('bookings', function (Blueprint $table): void {
                $table->dropColumn('no_show_at');
            });
        }
    }
};
