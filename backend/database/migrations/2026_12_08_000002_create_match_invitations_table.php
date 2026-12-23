<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Schéma historique initial; la migration suivante le remplace par les colonnes utilisées actuellement.
    public function up(): void
    {
        Schema::create('match_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('email');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['booking_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_invitations');
    }
};
