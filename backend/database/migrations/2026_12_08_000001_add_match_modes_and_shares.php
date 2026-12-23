<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->string('payment_status', 20)->default('paid')->change();
            $table->string('cancelled_by', 20)->nullable()->change();
            $table->string('match_mode', 10)->default('solo');
            $table->string('invite_code', 16)->nullable()->unique();
            $table->decimal('share_per_player', 7, 3)->nullable();
            $table->decimal('organizer_share', 7, 3)->nullable();
            $table->unsignedTinyInteger('min_players')->nullable();
            $table->timestamp('reminded_at')->nullable();
        });

        Schema::table('match_players', function (Blueprint $table): void {
            $table->decimal('amount', 7, 3)->nullable();
            $table->string('payment_status', 20)->default('pending');
            $table->string('payment_ref', 30)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
        });

        Schema::table('clubs', function (Blueprint $table): void {
            $table->boolean('allow_open_matches')->default(true);
        });

        $ratio = (float) config('terrain.match_min_ratio', 0.8);
        $rounding = (float) config('terrain.share_rounding', 0.1);
        DB::table('bookings')->where('is_open', true)->orderBy('id')->chunkById(100, function ($bookings) use ($ratio, $rounding): void {
            foreach ($bookings as $booking) {
                $present = max(1, (int) ($booking->players_present ?? 1));
                $needed = max(1, (int) ($booking->players_needed ?? 1));
                $total = $present + $needed;
                $price = (float) $booking->price;
                $share = round(ceil(($price / $total) / $rounding) * $rounding, 3);
                $organizerShare = round($price - ($share * $needed), 3);
                $minPlayers = min($total, max(2, (int) ceil($total * $ratio)));

                DB::table('bookings')->where('id', $booking->id)->update([
                    'match_mode' => 'open',
                    'share_per_player' => $share,
                    'organizer_share' => $organizerShare,
                    'min_players' => $minPlayers,
                ]);
            }
        });
    }

    public function down(): void
    {
        DB::table('bookings')->where('payment_status', 'partial')->update(['payment_status' => 'unpaid']);
        DB::table('bookings')->where('cancelled_by', 'system')->update(['cancelled_by' => null]);

        Schema::table('clubs', function (Blueprint $table): void {
            $table->dropColumn('allow_open_matches');
        });

        Schema::table('match_players', function (Blueprint $table): void {
            $table->dropColumn(['amount', 'payment_status', 'payment_ref', 'paid_at', 'refunded_at']);
        });

        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropUnique(['invite_code']);
            $table->dropColumn([
                'match_mode',
                'invite_code',
                'share_per_player',
                'organizer_share',
                'min_players',
                'reminded_at',
            ]);
            $table->enum('payment_status', ['paid', 'unpaid', 'no_show'])->default('paid')->change();
            $table->enum('cancelled_by', ['player', 'owner'])->nullable()->change();
        });
    }
};
