<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ajoute un état distinct pour les invitations annulées par leur organisateur.
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE match_invitations MODIFY status ENUM('pending','accepted','declined','expired','cancelled') NOT NULL DEFAULT 'pending'");
        } elseif (Schema::getConnection()->getDriverName() === 'sqlite') {
            Schema::table('match_invitations', function (Blueprint $table): void {
                $table->string('status', 20)->default('pending')->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::table('match_invitations')->where('status', 'cancelled')->update(['status' => 'declined']);
            DB::statement("ALTER TABLE match_invitations MODIFY status ENUM('pending','accepted','declined','expired') NOT NULL DEFAULT 'pending'");
        }
    }
};
