<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ActivityLogController extends Controller
{
    /**
     * Afficher la liste des logs d'activité
     */
    public function index(Request $request): JsonResponse
    {
        try {
            // Vérifier que l'utilisateur connecté est admin
            if (!$request->user()->isAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Vous n\'avez pas les droits pour voir les logs',
                ], 403);
            }

            $query = ActivityLog::with('user');

            // Filtrage par action
            if ($request->has('action') && $request->action) {
                $query->byAction($request->action);
            }

            // Filtrage par utilisateur
            if ($request->has('user_id') && $request->user_id) {
                $query->byUser($request->user_id);
            }

            // Filtrage par date
            if ($request->has('from_date') && $request->from_date) {
                $query->whereDate('created_at', '>=', $request->from_date);
            }

            if ($request->has('to_date') && $request->to_date) {
                $query->whereDate('created_at', '<=', $request->to_date);
            }

            // Tri
            $query->orderBy('created_at', 'desc');

            // Pagination
            $perPage = $request->get('per_page', 20);
            $logs = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $logs,
            ]);

        } catch (\Exception $e) {
            Log::error('Erreur lors de la récupération des logs', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des logs',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Afficher un log spécifique
     */
    public function show(Request $request, ActivityLog $activityLog): JsonResponse
    {
        try {
            // Vérifier que l'utilisateur connecté est admin
            if (!$request->user()->isAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Vous n\'avez pas les droits pour voir ce log',
                ], 403);
            }

            $activityLog->load('user');

            return response()->json([
                'success' => true,
                'data' => [
                    'log' => $activityLog,
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Erreur lors de la récupération du log', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération du log',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Obtenir les statistiques des logs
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
                'total_logs' => ActivityLog::count(),
                'logins' => ActivityLog::where('action', 'login')->count(),
                'logouts' => ActivityLog::where('action', 'logout')->count(),
                'creates' => ActivityLog::where('action', 'create')->count(),
                'updates' => ActivityLog::where('action', 'update')->count(),
                'deletes' => ActivityLog::where('action', 'delete')->count(),
                'password_resets' => ActivityLog::where('action', 'reset_password')->count(),
                'today_logs' => ActivityLog::whereDate('created_at', today())->count(),
                'this_week_logs' => ActivityLog::whereBetween('created_at', [
                    now()->startOfWeek(),
                    now()->endOfWeek()
                ])->count(),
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