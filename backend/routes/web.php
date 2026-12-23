<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AuthController as ApiAuthController;
use App\Http\Controllers\Api\CatalogController as ApiCatalogController;
use App\Http\Controllers\Api\Owner\BookingController as OwnerApiBookingController;
use App\Http\Controllers\Api\Owner\ClubController as OwnerApiClubController;
use App\Http\Controllers\Api\Owner\CourtController as OwnerApiCourtController;
use App\Http\Controllers\Api\Owner\DashboardController as OwnerApiDashboardController;
use App\Http\Controllers\Api\Owner\OnboardingController as OwnerApiOnboardingController;
use App\Http\Controllers\Api\Owner\PlanningController as OwnerApiPlanningController;
use App\Http\Controllers\Api\Owner\ReviewController as OwnerApiReviewController;
use App\Http\Controllers\Api\Player\BookingController as PlayerApiBookingController;
use App\Http\Controllers\Api\Player\DashboardController as PlayerApiDashboardController;
use App\Http\Controllers\Api\Player\FavoriteController as PlayerApiFavoriteController;
use App\Http\Controllers\Api\Player\MatchController as PlayerApiMatchController;
use App\Http\Controllers\Api\Player\ReviewController as PlayerApiReviewController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CourtController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MatchController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Owner\BookingController as OwnerBookingController;
use App\Http\Controllers\Owner\ClubController;
use App\Http\Controllers\Owner\CourtController as OwnerCourtController;
use App\Http\Controllers\Owner\ReviewController as OwnerReviewController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReviewController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->group(function () {
    Route::get('/csrf-token', [ApiAuthController::class, 'csrfToken']);
    Route::get('/home', [ApiCatalogController::class, 'home']);
    Route::get('/reference-data', [ApiCatalogController::class, 'referenceData']);
    Route::get('/courts', [ApiCatalogController::class, 'courts']);
    Route::get('/courts/{court}', [ApiCatalogController::class, 'court']);
    Route::post('/login', [ApiAuthController::class, 'login'])->middleware(['guest', 'throttle:6,1']);
    Route::post('/register', [ApiAuthController::class, 'register'])->middleware(['guest', 'throttle:10,1']);
    Route::middleware('auth')->group(function () {
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/read', [NotificationController::class, 'read']);
        Route::get('/user', [ApiAuthController::class, 'currentUser']);
        Route::post('/logout', [ApiAuthController::class, 'logout']);
        Route::get('/bookings', [PlayerApiBookingController::class, 'bookings']);
        Route::put('/bookings/{booking}', [PlayerApiBookingController::class, 'updateBooking']);
        Route::delete('/bookings/{booking}', [PlayerApiBookingController::class, 'cancelBooking']);
        Route::get('/favorites', [PlayerApiFavoriteController::class, 'favorites']);
        Route::post('/clubs/{club}/favorite', [PlayerApiFavoriteController::class, 'addFavorite']);
        Route::delete('/clubs/{club}/favorite', [PlayerApiFavoriteController::class, 'removeFavorite']);
        Route::post('/bookings', [PlayerApiBookingController::class, 'createBooking']);
        Route::patch('/profile', [AccountController::class, 'updateProfile']);
        Route::put('/password', [AccountController::class, 'updatePassword']);
        Route::get('/matches', [PlayerApiMatchController::class, 'matches']);
        Route::post('/bookings/{booking}/match', [PlayerApiMatchController::class, 'openMatch']);
        Route::delete('/bookings/{booking}/match', [PlayerApiMatchController::class, 'closeMatch']);
        Route::post('/bookings/{booking}/match/reopen', [PlayerApiMatchController::class, 'reopenMatch']);
        Route::post('/bookings/{booking}/match/solo', [PlayerApiMatchController::class, 'makeMatchSolo']);
        Route::post('/bookings/{booking}/match/invite-code', [PlayerApiMatchController::class, 'regenerateMatchInviteCode']);
        Route::post('/bookings/{booking}/match/invitations', [PlayerApiMatchController::class, 'sendMatchInvitation']);
        Route::middleware('role:player')->prefix('matches/invite')->group(function () {
            Route::get('/{code}', [PlayerApiMatchController::class, 'matchInvite'])->middleware('throttle:20,1');
            Route::post('/{code}/players', [PlayerApiMatchController::class, 'joinInviteMatch'])->middleware('throttle:20,1');
        });
        Route::post('/matches/{booking}/players', [PlayerApiMatchController::class, 'joinMatch']);
        Route::delete('/matches/{booking}/players', [PlayerApiMatchController::class, 'leaveMatch']);
        Route::post('/bookings/{booking}/review', [PlayerApiReviewController::class, 'createReview']);
        Route::put('/reviews/{review}', [PlayerApiReviewController::class, 'updateReview']);
        Route::delete('/reviews/{review}', [PlayerApiReviewController::class, 'deleteReview']);
        Route::middleware('role:player')->prefix('player')->group(function () {
            Route::get('/dashboard', [PlayerApiDashboardController::class, 'dashboard']);
            Route::get('/invitations', [PlayerApiMatchController::class, 'playerInvitations']);
        });
        Route::middleware('role:player')->group(function () {
            Route::post('/invitations/{invitation}/accept', [PlayerApiMatchController::class, 'acceptMatchInvitation']);
            Route::post('/invitations/{invitation}/decline', [PlayerApiMatchController::class, 'declineMatchInvitation']);
        });
        Route::middleware('role:owner')->prefix('owner/onboarding')->group(function () {
            Route::get('/', [OwnerApiOnboardingController::class, 'show'])->name('api.owner.onboarding.show');
            Route::put('/step/{step}', [OwnerApiOnboardingController::class, 'saveStep'])
                ->where('step', '[1-5]')
                ->name('api.owner.onboarding.step');
            Route::post('/photos', [OwnerApiOnboardingController::class, 'uploadPhoto'])->name('api.owner.onboarding.photos.store');
            Route::delete('/photos/{photo}', [OwnerApiOnboardingController::class, 'deletePhoto'])->name('api.owner.onboarding.photos.destroy');
            Route::post('/publish', [OwnerApiOnboardingController::class, 'publish'])->name('api.owner.onboarding.publish');
        });
        Route::middleware(['role:owner', 'owner.onboarded'])->prefix('owner')->group(function () {
            Route::get('/dashboard', [OwnerApiDashboardController::class, 'ownerDashboard']);
            Route::get('/planning', [OwnerApiPlanningController::class, 'ownerPlanning']);
            Route::post('/bookings/{booking}/mark-paid', [OwnerApiBookingController::class, 'markOwnerBookingPaid']);
            Route::post('/bookings/{booking}/players/{player}/mark-paid', [OwnerApiBookingController::class, 'markOwnerMatchPlayerPaid']);
            Route::post('/bookings/{booking}/mark-no-show', [OwnerApiBookingController::class, 'markOwnerBookingNoShow']);
            Route::post('/bookings', [OwnerApiBookingController::class, 'createOwnerBooking']);
            Route::post('/courts/{court}/blocks', [OwnerApiCourtController::class, 'createCourtBlock']);
            Route::delete('/courts/{court}/blocks', [OwnerApiCourtController::class, 'deleteCourtBlockById']);
            Route::delete('/courts/{court}/blocks/{block}', [OwnerApiCourtController::class, 'deleteCourtBlock']);
            Route::patch('/clubs/{club}/courts/{court}/active', [OwnerApiCourtController::class, 'updateCourtActive']);
            Route::get('/reviews', [OwnerApiReviewController::class, 'ownerReviews']);
            Route::put('/reviews/{review}/reply', [OwnerApiReviewController::class, 'replyToReview']);
            Route::get('/clubs', [OwnerApiClubController::class, 'ownerClubs']);
            Route::post('/clubs', [OwnerApiClubController::class, 'createClub']);
            Route::put('/clubs/{club}', [OwnerApiClubController::class, 'updateClub']);
            Route::delete('/clubs/{club}', [OwnerApiClubController::class, 'deleteClub']);
            Route::get('/clubs/{club}/courts', [OwnerApiCourtController::class, 'ownerCourts']);
            Route::post('/clubs/{club}/courts', [OwnerApiCourtController::class, 'createCourt']);
            Route::put('/clubs/{club}/courts/{court}', [OwnerApiCourtController::class, 'updateCourt']);
            Route::post('/clubs/{club}/courts/{court}/photo', [OwnerApiCourtController::class, 'uploadCourtPhoto']);
            Route::delete('/clubs/{club}/courts/{court}', [OwnerApiCourtController::class, 'deleteCourt']);
            Route::get('/bookings', [OwnerApiBookingController::class, 'ownerBookings']);
        });
    });
});

Route::get('/', HomeController::class)->name('home');
Route::get('/courts', [CourtController::class, 'index'])->name('courts.index');
Route::get('/courts/{court}', [CourtController::class, 'show'])->name('courts.show');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', fn () => redirect()->route('home'))->name('dashboard');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware(['auth', 'role:player'])->group(function () {
    Route::get('/courts/{court}/book', [BookingController::class, 'create'])->name('bookings.create');
    Route::get('/bookings', [BookingController::class, 'index'])->name('bookings.index');
    Route::post('/bookings', [BookingController::class, 'store'])->name('bookings.store');
    Route::get('/bookings/{booking}', [BookingController::class, 'show'])->name('bookings.show');
    Route::get('/bookings/{booking}/edit', [BookingController::class, 'edit'])->name('bookings.edit');
    Route::put('/bookings/{booking}', [BookingController::class, 'update'])->name('bookings.update');
    Route::delete('/bookings/{booking}', [BookingController::class, 'destroy'])->name('bookings.destroy');

    Route::get('/matches', [MatchController::class, 'index'])->name('matches.index');
    // Consultation et réponse aux invitations envoyées ou reçues par un joueur.
    Route::get('/matches/invitations', [MatchController::class, 'invitations'])->name('matches.invitations');
    Route::post('/invitations/{invitation}/accept', [MatchController::class, 'acceptInvitation'])->name('matches.invitations.accept');
    Route::post('/invitations/{invitation}/decline', [MatchController::class, 'declineInvitation'])->name('matches.invitations.decline');
    Route::delete('/invitations/{invitation}', [MatchController::class, 'cancelInvitation'])->name('matches.invitations.cancel');
    Route::post('/bookings/{booking}/invitations', [MatchController::class, 'invite'])->name('matches.invitations.store');
    Route::post('/bookings/{booking}/match', [MatchController::class, 'store'])->name('matches.store');
    Route::put('/bookings/{booking}/match', [MatchController::class, 'update'])->name('matches.update');
    Route::delete('/bookings/{booking}/match', [MatchController::class, 'destroy'])->name('matches.destroy');
    Route::post('/matches/{booking}/players', [MatchController::class, 'join'])->name('matches.join');
    Route::delete('/matches/{booking}/players', [MatchController::class, 'leave'])->name('matches.leave');

    Route::get('/favorites', [FavoriteController::class, 'index'])->name('favorites.index');
    Route::post('/clubs/{club}/favorite', [FavoriteController::class, 'store'])->name('favorites.store');
    Route::delete('/clubs/{club}/favorite', [FavoriteController::class, 'destroy'])->name('favorites.destroy');

    Route::post('/bookings/{booking}/review', [ReviewController::class, 'store'])->name('reviews.store');
    Route::put('/reviews/{review}', [ReviewController::class, 'update'])->name('reviews.update');
    Route::delete('/reviews/{review}', [ReviewController::class, 'destroy'])->name('reviews.destroy');
});

Route::middleware(['auth', 'role:owner'])->prefix('owner')->name('owner.')->group(function () {
    Route::post('/clubs/{club}/publish', [ClubController::class, 'publish'])->name('clubs.publish');
    Route::resource('clubs', ClubController::class)->except(['show']);
    Route::resource('clubs.courts', OwnerCourtController::class)->except(['show']);
    Route::get('/bookings', [OwnerBookingController::class, 'index'])->name('bookings.index');
    Route::delete('/bookings/{booking}', [OwnerBookingController::class, 'destroy'])->name('bookings.destroy');
    Route::get('/reviews', [OwnerReviewController::class, 'index'])->name('reviews.index');
    Route::post('/reviews/{review}/reply', [OwnerReviewController::class, 'reply'])->name('reviews.reply');
});

require __DIR__.'/auth.php';
