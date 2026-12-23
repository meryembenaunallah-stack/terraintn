<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('onboarding_completed_at')->nullable();
        });

        Schema::table('clubs', function (Blueprint $table): void {
            $table->string('logo_path')->nullable();
            $table->string('cover_path')->nullable();
            $table->json('amenities')->nullable();
            $table->json('opening_days')->nullable();
            $table->json('opening_hours')->nullable();
            $table->unsignedSmallInteger('cancellation_hours')->default(24);
            $table->enum('status', ['draft', 'published'])->default('draft');
            $table->unsignedTinyInteger('onboarding_step')->default(1);
        });

        DB::table('clubs')->update(['status' => 'published']);

        DB::table('users')
            ->where('role', 'owner')
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('clubs')
                    ->whereColumn('clubs.owner_id', 'users.id');
            })
            ->update(['onboarding_completed_at' => now()]);

        Schema::create('club_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->unsignedTinyInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['club_id', 'position']);
        });

        Schema::table('courts', function (Blueprint $table): void {
            $table->enum('payment_mode', ['online', 'on_site'])->default('online');
            $table->boolean('is_active')->default(true);
            $table->string('photo_path')->nullable();
        });

        Schema::table('bookings', function (Blueprint $table): void {
            $table->enum('status', ['confirmed', 'cancelled'])
                ->default('confirmed')
                ->change();
            $table->enum('payment_status', ['paid', 'unpaid', 'no_show'])->default('paid');
            $table->timestamp('no_show_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropColumn(['payment_status', 'no_show_at']);
            $table->enum('status', ['confirmed', 'cancelled'])->default('confirmed')->change();
        });

        Schema::table('courts', function (Blueprint $table): void {
            $table->dropColumn([
                'payment_mode',
                'is_active',
                'photo_path',
            ]);
        });

        Schema::dropIfExists('club_photos');

        Schema::table('clubs', function (Blueprint $table): void {
            $table->dropColumn([
                'logo_path',
                'cover_path',
                'amenities',
                'opening_days',
                'opening_hours',
                'cancellation_hours',
                'status',
                'onboarding_step',
            ]);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('onboarding_completed_at');
        });
    }
};
