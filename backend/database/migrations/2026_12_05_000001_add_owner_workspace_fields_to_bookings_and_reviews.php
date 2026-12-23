<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->enum('cancelled_by', ['player', 'owner'])->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->enum('source', ['online', 'walk_in'])->default('online');
            $table->string('customer_name')->nullable();
            $table->string('customer_phone', 8)->nullable();
            $table->foreignId('user_id')->nullable()->change();
            $table->string('payment_ref', 30)->nullable()->change();
        });

        Schema::table('reviews', function (Blueprint $table): void {
            $table->text('owner_reply')->nullable();
            $table->timestamp('owner_replied_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table): void {
            $table->dropColumn(['owner_reply', 'owner_replied_at']);
        });

        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropColumn(['cancelled_by', 'cancel_reason', 'source', 'customer_name', 'customer_phone']);
            $table->string('payment_ref', 30)->nullable(false)->change();
            $table->foreignId('user_id')->nullable(false)->change();
        });
    }
};
