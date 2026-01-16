<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class AuthController extends Controller
{
    /**
     * Connexion d'un utilisateur
     */
    public function login(LoginRequest $request): JsonResponse
    {
        try {
            $credentials = $request->validated();

            // Trouver l'utilisateur par login
            $user = User::where('login', $credentials['login'])->first();

            // Vérifier si l'utilisateur existe
            if (!$user) {
                Log::warning('Tentative de connexion avec login inexistant', [
                    'login' => $request->login,
                    'ip' => $request->ip()
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Login ou mot de passe incorrect',
                ], 401);
            }

            // Vérifier si le compte est actif
            if (!$user->isActive()) {
                Log::warning('Tentative de connexion sur compte inactif', [
                    'login' => $user->login,
                    'ip' => $request->ip()
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Votre compte est inactif. Contactez l\'administrateur.',
                ], 403);
            }

            // Vérifier si le mot de passe est défini
            if (!$user->password) {
                return response()->json([
                    'success' => false,
                    'message' => 'Vous devez d\'abord définir votre mot de passe.',
                    'requires_password_reset' => true,
                    'user_id' => $user->id,
                ], 403);
            }

            // Vérifier le mot de passe
            if (!Hash::check($credentials['password'], $user->password)) {
                Log::warning('Tentative de connexion avec mauvais mot de passe', [
                    'login' => $user->login,
                    'ip' => $request->ip()
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Login ou mot de passe incorrect',
                ], 401);
            }

            // Générer le token
            $token = $user->createToken('auth_token')->plainTextToken;

            // Vérifier si c'est le premier login
            $firstLogin = $user->first_login;
            
            if ($firstLogin) {
                $user->first_login = false;
                $user->save();
            }

            // Logger la connexion
            ActivityLog::create([
                'user_id' => $user->id,
                'action' => 'login',
                'description' => "Connexion réussie de {$user->full_name}",
                'model' => 'User',
                'model_id' => $user->id,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            Log::info("Connexion réussie: {$user->login}", [
                'user_id' => $user->id,
                'ip' => $request->ip()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Connexion réussie',
                'data' => [
                    'user' => $user,
                    'token' => $token,
                    'first_login' => $firstLogin,
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Erreur lors de la connexion', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la connexion',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Réinitialiser le mot de passe (premier login)
     */
    public function resetPassword(ResetPasswordRequest $request, $userId): JsonResponse
    {
        try {
            $user = User::findOrFail($userId);

            // Vérifier que le compte n'a pas encore de mot de passe
            if ($user->password) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ce compte a déjà un mot de passe défini.',
                ], 400);
            }

            $validated = $request->validated();

            // Définir le mot de passe
            $user->password = Hash::make($validated['password']);
            $user->is_active = true; // Activer le compte
            $user->first_login = true; // Garder first_login à true jusqu'à la vraie connexion
            $user->save();

            // Logger l'action
            ActivityLog::create([
                'user_id' => null, // Pas encore connecté
                'action' => 'reset_password',
                'description' => "Mot de passe défini pour {$user->full_name}",
                'model' => 'User',
                'model_id' => $user->id,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            Log::info("Mot de passe défini: {$user->login}", [
                'user_id' => $user->id,
                'ip' => $request->ip()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Mot de passe défini avec succès. Vous pouvez maintenant vous connecter.',
            ]);

        } catch (\Exception $e) {
            Log::error('Erreur lors de la réinitialisation du mot de passe', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la réinitialisation du mot de passe',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Déconnexion de l'utilisateur
     */
    public function logout(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            // Logger la déconnexion
            ActivityLog::log(
                'logout',
                "Déconnexion de {$user->full_name}",
                'User',
                $user->id
            );

            Log::info("Déconnexion: {$user->login}", [
                'user_id' => $user->id,
                'ip' => $request->ip()
            ]);

            // Supprimer tous les tokens de l'utilisateur
            $user->tokens()->delete();

            return response()->json([
                'success' => true,
                'message' => 'Déconnexion réussie',
            ]);

        } catch (\Exception $e) {
            Log::error('Erreur lors de la déconnexion', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la déconnexion',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Obtenir le profil de l'utilisateur connecté
     */
    public function user(Request $request): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => [
                    'user' => $request->user(),
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Erreur lors de la récupération du profil', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération du profil',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}