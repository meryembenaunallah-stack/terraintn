<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Remplace l'ancien schéma par un modèle qui relie l'invitation au match, à l'organisateur et, si connu, au joueur invité.
        Schema::rename('match_invitations', 'match_invitations_legacy');
        Schema::create('match_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id');
            $table->foreign('booking_id', 'match_invitations_booking_fk')
                ->references('id')->on('bookings')->cascadeOnDelete();
            $table->foreignId('inviter_id');
            $table->foreign('inviter_id', 'match_invitations_inviter_fk')
                ->references('id')->on('users')->cascadeOnDelete();
            $table->foreignId('invitee_id')->nullable();
            $table->foreign('invitee_id', 'match_invitations_invitee_fk')
                ->references('id')->on('users')->nullOnDelete();
            $table->string('invitee_email');
            $table->text('message')->nullable();
            $table->enum('status', ['pending', 'accepted', 'declined', 'expired'])->default('pending');
            $table->timestamps();
            $table->unique(['booking_id', 'invitee_email'], 'match_invitations_booking_invitee_unique');
        });

        // Conserve les anciennes invitations et rattache celles dont l'adresse correspond déjà à un compte.
        DB::table('match_invitations_legacy')->orderBy('id')->chunkById(100, function ($rows): void {
            foreach ($rows as $row) {
                $inviteeId = DB::table('users')
                    ->whereRaw('LOWER(email) = ?', [mb_strtolower($row->email)])
                    ->value('id');

                DB::table('match_invitations')->insert([
                    'id' => $row->id,
                    'booking_id' => $row->booking_id,
                    'inviter_id' => $row->invited_by_user_id,
                    'invitee_id' => $inviteeId,
                    'invitee_email' => mb_strtolower($row->email),
                    'message' => null,
                    'status' => 'pending',
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ]);
            }
        });

        Schema::drop('match_invitations_legacy');
    }

    public function down(): void
    {
        Schema::rename('match_invitations', 'match_invitations_current');
        Schema::create('match_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('email');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['booking_id', 'email']);
        });

        DB::table('match_invitations_current')->orderBy('id')->chunkById(100, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('match_invitations')->insert([
                    'id' => $row->id,
                    'booking_id' => $row->booking_id,
                    'invited_by_user_id' => $row->inviter_id,
                    'email' => $row->invitee_email,
                    'sent_at' => $row->created_at,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ]);
            }
        });

        Schema::drop('match_invitations_current');
    }
};
