<?php

use App\Http\Controllers\Auth\MilitaireRegistrationController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\ChefPosteController;
use App\Http\Controllers\GardeController;
use App\Http\Controllers\MilitaireController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PosteController;
use App\Http\Controllers\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Routes d'authentification
Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('api.login');
Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth:sanctum')
    ->name('api.logout');

// Routes pour la réinitialisation de mot de passe
Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
    ->middleware('guest')
    ->name('api.password.email');

Route::post('/reset-password', [NewPasswordController::class, 'store'])
    ->middleware('guest')
    ->name('api.password.store');

Route::middleware(['auth:sanctum'])->get('/user', function (Request $request) {
    $user = $request->user();
    return response()->json([
        'user' => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'matricule' => $user->matricule,
            'role' => $user->role,
        ],
    ], 200);
});

// Route pour la création de compte militaire (accessible sans authentification)
Route::post('/register-militaire', [MilitaireRegistrationController::class, 'store'])
    ->middleware('guest')
    ->name('api.register.militaire');

// Routes pour la gestion des militaires
Route::get('/militaires', [MilitaireController::class, 'index'])
    ->name('api.militaires.index');

Route::post('/militaires', [MilitaireController::class, 'store'])
    ->name('api.militaires.store');

Route::get('/militaires/{id}', [MilitaireController::class, 'show'])
    ->name('api.militaires.show');

Route::put('/militaires/{id}', [MilitaireController::class, 'update'])
    ->name('api.militaires.update');

Route::patch('/militaires/{id}', [MilitaireController::class, 'update'])
    ->name('api.militaires.update.patch');

Route::delete('/militaires/{id}', [MilitaireController::class, 'destroy'])
    ->name('api.militaires.destroy');

// Routes pour le profil du militaire connecté (nécessite authentification)
Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/militaires/profile/me', [MilitaireController::class, 'getMyProfile'])
        ->name('api.militaires.profile.me');
    Route::put('/militaires/profile/me', [MilitaireController::class, 'updateMyProfile'])
        ->name('api.militaires.profile.update');
    Route::post('/militaires/profile/change-password', [MilitaireController::class, 'changePassword'])
        ->name('api.militaires.profile.changePassword');
});

// Routes pour la gestion des chefs de poste
Route::get('/chefs-postes', [ChefPosteController::class, 'index'])
    ->name('api.chefs-postes.index');

Route::get('/chefs-postes/{id}', [ChefPosteController::class, 'show'])
    ->name('api.chefs-postes.show');

// Routes pour la gestion des postes
Route::get('/postes', [PosteController::class, 'index'])
    ->name('api.postes.index');

Route::get('/postes/{id}', [PosteController::class, 'show'])
    ->name('api.postes.show');

Route::post('/postes', [PosteController::class, 'store'])
    ->name('api.postes.store');

Route::put('/postes/{id}', [PosteController::class, 'update'])
    ->name('api.postes.update');

Route::patch('/postes/{id}', [PosteController::class, 'update'])
    ->name('api.postes.update.patch');

Route::delete('/postes/{id}', [PosteController::class, 'destroy'])
    ->name('api.postes.destroy');

// Routes pour les affectations de postes
Route::get('/postes/{id}/affectations', [PosteController::class, 'listAffectations'])
    ->name('api.postes.affectations.index');

Route::post('/postes/{id}/affectations', [PosteController::class, 'createAffectation'])
    ->name('api.postes.affectations.store');

Route::post('/postes/{posteId}/affectations/{affectationId}/terminer', [PosteController::class, 'terminerAffectation'])
    ->name('api.postes.affectations.terminer');

// Routes pour la gestion des gardes
Route::prefix('gardes')->group(function () {
    Route::get('/', [GardeController::class, 'index'])->name('api.gardes.index');
    Route::post('/', [GardeController::class, 'store'])->name('api.gardes.store');
    Route::get('/{id}', [GardeController::class, 'show'])->name('api.gardes.show');
    Route::put('/{id}', [GardeController::class, 'update'])->name('api.gardes.update');
    Route::patch('/{id}', [GardeController::class, 'update'])->name('api.gardes.update.patch');
    Route::delete('/{id}', [GardeController::class, 'destroy'])->name('api.gardes.destroy');
    Route::post('/{id}/commentaires', [GardeController::class, 'addCommentaire'])->name('api.gardes.commentaires.store');
    Route::post('/{id}/signaler-fin', [GardeController::class, 'signalerFinGarde'])->middleware('auth:sanctum')->name('api.gardes.signaler-fin');
    Route::post('/{id}/signaler-imprevu', [GardeController::class, 'signalerImprevu'])->middleware('auth:sanctum')->name('api.gardes.signaler-imprevu');
});

// Routes pour la gestion des utilisateurs
Route::prefix('users')->group(function () {
    Route::get('/', [UserController::class, 'index'])->name('api.users.index');
    Route::get('/{id}', [UserController::class, 'show'])->name('api.users.show');
});

// Routes pour la gestion des notifications
Route::prefix('notifications')->group(function () {
    Route::get('/', [NotificationController::class, 'index'])->name('api.notifications.index');
    Route::post('/', [NotificationController::class, 'store'])->name('api.notifications.store');
    Route::post('/notify-chef-admin', [NotificationController::class, 'notifyChefAndAdmin'])->name('api.notifications.notifyChefAndAdmin');
    Route::post('/{id}/seen', [NotificationController::class, 'markAsSeen'])->name('api.notifications.markAsSeen');
    Route::post('/mark-all-seen', [NotificationController::class, 'markAllAsSeen'])->name('api.notifications.markAllAsSeen');
    Route::post('/{id}/confirmer', [NotificationController::class, 'confirmer'])->middleware('auth:sanctum')->name('api.notifications.confirmer');
    Route::post('/{id}/rejeter', [NotificationController::class, 'rejeter'])->middleware('auth:sanctum')->name('api.notifications.rejeter');
    Route::delete('/{id}', [NotificationController::class, 'destroy'])->name('api.notifications.destroy');
});
