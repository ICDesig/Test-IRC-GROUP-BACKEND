<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UserRequest;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class UserController extends Controller
{
    /**
     * Afficher la liste des utilisateurs
     */
public function index(Request $request): JsonResponse
{
    try {
        $query = User::query();

        // ✅ CORRECTION : Utiliser filled() au lieu de has()
        // filled() vérifie que la valeur existe ET n'est pas vide
        
        // Recherche
        if ($request->filled('search')) {
            $query->search($request->search);
        }

        // Filtrage par rôle
        if ($request->filled('role')) {
            $query->byRole($request->role);
        }

        // Filtrage par statut
        if ($request->filled('is_active')) {
            $query->where('is_active', $request->is_active);
        }

        // Tri
        $sortField = $request->get('sort_field', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortField, $sortOrder);

        // Pagination
        $perPage = $request->get('per_page', 15);
        $users = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $users,
        ]);

    } catch (\Exception $e) {
        Log::error('Erreur lors de la récupération des utilisateurs', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]);

        return response()->json([
            'success' => false,
            'message' => 'Erreur lors de la récupération des utilisateurs',
            'error' => $e->getMessage(),
        ], 500);
    }
}

    /**
     * Générer les suggestions de login
     */
    public function generateLoginSuggestions(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'first_name' => 'required|string',
                'last_name' => 'required|string',
            ]);

            $suggestions = User::generateLoginSuggestions(
                $request->first_name,
                $request->last_name
            );

            // Vérifier la disponibilité de chaque suggestion
            $availableSuggestions = [];
            foreach ($suggestions as $suggestion) {
                $availableSuggestions[] = [
                    'login' => $suggestion,
                    'available' => !User::where('login', $suggestion)->exists(),
                ];
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'suggestions' => $availableSuggestions,
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Erreur lors de la génération des suggestions', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la génération des suggestions',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Créer un nouvel utilisateur
     */
    public function store(UserRequest $request): JsonResponse
    {
        try {
            // Vérifier que l'utilisateur connecté est admin
            if (!$request->user()->isAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Vous n\'avez pas les droits pour effectuer cette action',
                ], 403);
            }

            $validated = $request->validated();

            // Générer les suggestions de login
            $suggestions = User::generateLoginSuggestions(
                $validated['first_name'],
                $validated['last_name']
            );

            // Utiliser le login sélectionné ou le premier disponible
            $login = $validated['selected_login'] ?? $validated['login'] ?? User::selectAvailableLogin($suggestions);

            // Créer l'utilisateur
            $user = User::create([
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'login' => $login,
                'email' => $validated['email'] ?? null,
                'password' => null, // Pas de mot de passe au début
                'phone' => $validated['phone'] ?? null,
                'position' => $validated['position'] ?? null,
                'department' => $validated['department'] ?? null,
                'role' => $validated['role'],
                'is_active' => false, // Inactif par défaut
                'first_login' => true,
                'address' => $validated['address'] ?? null,
                'hire_date' => $validated['hire_date'] ?? null,
                'login_suggestions' => $suggestions,
            ]);

            // Logger l'action
            ActivityLog::log(
                'create',
                "Utilisateur créé: {$user->full_name} (Login: {$user->login})",
                'User',
                $user->id,
                null,
                $user->toArray()
            );

            Log::info("Utilisateur créé: {$user->login}", [
                'user_id' => $user->id,
                'created_by' => $request->user()->id
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Utilisateur créé avec succès. Le compte est inactif jusqu\'à la définition du mot de passe.',
                'data' => [
                    'user' => $user,
                ],
            ], 201);

        } catch (\Exception $e) {
            Log::error('Erreur lors de la création de l\'utilisateur', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la création de l\'utilisateur',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Afficher un utilisateur spécifique
     */
    public function show(Request $request, User $user): JsonResponse
    {
        try {
            // Vérifier les permissions
            if (!$request->user()->isAdmin() && $request->user()->id !== $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Vous n\'avez pas les droits pour voir cet utilisateur',
                ], 403);
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'user' => $user,
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Erreur lors de la récupération de l\'utilisateur', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération de l\'utilisateur',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Mettre à jour un utilisateur
     */
    public function update(UserRequest $request, User $user): JsonResponse
    {
        try {
            // Vérifier les permissions
            if (!$request->user()->isAdmin() && $request->user()->id !== $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Vous n\'avez pas les droits pour modifier cet utilisateur',
                ], 403);
            }

            $validated = $request->validated();
            $oldValues = $user->toArray();

            // Mettre à jour les données
            $user->first_name = $validated['first_name'];
            $user->last_name = $validated['last_name'];
            $user->email = $validated['email'] ?? null;
            $user->phone = $validated['phone'] ?? null;
            $user->position = $validated['position'] ?? null;
            $user->department = $validated['department'] ?? null;
            $user->address = $validated['address'] ?? null;
            $user->hire_date = $validated['hire_date'] ?? null;

            // Seul un admin peut modifier le rôle et le statut
            if ($request->user()->isAdmin()) {
                $user->role = $validated['role'];
                if (isset($validated['is_active'])) {
                    $user->is_active = $validated['is_active'];
                }
            }

            $user->save();

            // Logger l'action
            ActivityLog::log(
                'update',
                "Utilisateur modifié: {$user->full_name}",
                'User',
                $user->id,
                $oldValues,
                $user->toArray()
            );

            Log::info("Utilisateur modifié: {$user->login}", [
                'user_id' => $user->id,
                'updated_by' => $request->user()->id
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Utilisateur mis à jour avec succès',
                'data' => [
                    'user' => $user->fresh(),
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Erreur lors de la mise à jour de l\'utilisateur', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour de l\'utilisateur',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Supprimer un utilisateur
     */
    public function destroy(Request $request, User $user): JsonResponse
    {
        try {
            // Vérifier que l'utilisateur connecté est admin
            if (!$request->user()->isAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Vous n\'avez pas les droits pour supprimer un utilisateur',
                ], 403);
            }

            // Empêcher la suppression de son propre compte
            if ($request->user()->id === $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Vous ne pouvez pas supprimer votre propre compte',
                ], 400);
            }

            $userName = $user->full_name;
            $userLogin = $user->login;
            $userId = $user->id;

            // Supprimer l'utilisateur (soft delete)
            $user->delete();

            // Logger l'action
            ActivityLog::log(
                'delete',
                "Utilisateur supprimé: {$userName} ({$userLogin})",
                'User',
                $userId,
                $user->toArray(),
                null
            );

            Log::info("Utilisateur supprimé: {$userLogin}", [
                'user_id' => $userId,
                'deleted_by' => $request->user()->id
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Utilisateur supprimé avec succès',
            ]);

        } catch (\Exception $e) {
            Log::error('Erreur lors de la suppression de l\'utilisateur', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la suppression de l\'utilisateur',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Obtenir les statistiques des utilisateurs
     */
    public function statistics(Request $request): JsonResponse
    {
        try {
            // Vérifier que l'utilisateur connecté est admin
            if (!$request->user()->isAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Vous n\'avez pas les droits pour voir ces statistiques',
                ], 403);
            }

            $statistics = [
                'total_users' => User::count(),
                'active_users' => User::where('is_active', true)->count(),
                'inactive_users' => User::where('is_active', false)->count(),
                'first_login_pending' => User::where('first_login', true)->whereNull('password')->count(),
                'admins' => User::where('role', 'admin')->count(),
                'managers' => User::where('role', 'manager')->count(),
                'employees' => User::where('role', 'employee')->count(),
            ];

            return response()->json([
                'success' => true,
                'data' => $statistics,
            ]);

        } catch (\Exception $e) {
            Log::error('Erreur lors de la récupération des statistiques', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des statistiques',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}