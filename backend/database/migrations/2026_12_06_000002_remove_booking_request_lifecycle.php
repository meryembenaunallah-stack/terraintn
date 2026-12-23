<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('bookings')->where('status', 'pending')->update(['status' => 'confirmed']);

        $legacyDeclines = DB::table('bookings')->whereIn('status', ['rejected', 'expired']);
        if (Schema::hasColumn('bookings', 'reject_reason') && Schema::hasColumn('bookings', 'cancel_reason')) {
            $legacyDeclines->update([
                'status' => 'cancelled',
                'cancelled_by' => 'owner',
                'cancel_reason' => DB::raw("COALESCE(reject_reason, 'Réservation annulée avant confirmation.')"),
                'cancelled_at' => DB::raw('COALESCE(responded_at, expires_at, CURRENT_TIMESTAMP)'),
            ]);
        } else {
            $legacyDeclines->update(['status' => 'cancelled']);
        }

        $bookingColumns = ['reject_reason', 'expires_at', 'responded_at'];
        $bookingColumns = array_values(array_filter($bookingColumns, fn (string $column) => Schema::hasColumn('bookings', $column)));
        if ($bookingColumns) {
            Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn($bookingColumns));
        }

        if (Schema::hasColumn('bookings', 'status')) {
            Schema::table('bookings', function (Blueprint $table): void {
                $table->enum('status', ['confirmed', 'cancelled'])->default('confirmed')->change();
            });
        }

        foreach ([
            'courts' => ['booking_mode', 'request_hold_minutes'],
            'clubs' => ['default_booking_mode', 'request_hold_minutes'],
        ] as $tableName => $columns) {
            $existingColumns = array_values(array_filter(
                $columns,
                fn (string $column) => Schema::hasColumn($tableName, $column)
            ));

            if ($existingColumns) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn($existingColumns));
            }
        }
    }

    public function down(): void
    {
    }
};
