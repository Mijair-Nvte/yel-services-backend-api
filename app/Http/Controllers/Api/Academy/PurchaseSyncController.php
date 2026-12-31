<?php

namespace App\Http\Controllers\Api\Academy;

use App\Http\Controllers\Controller;
use App\Models\OrgCompany;
use App\Models\OrgCourse;
use App\Services\Academy\CourseEnrollmentService;
use App\Services\Academy\RevenueCatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PurchaseSyncController extends Controller
{
    /**
     * POST /academy/companies/{companyUid}/purchases/sync
     *
     * Se llama después de pagar y al tocar "Restaurar compras".
     * Pregunta a RevenueCat qué compró el usuario e inscribe los cursos que falten.
     */
    public function sync(
        Request $request,
        string $companyUid,
        RevenueCatService $revenueCat,
        CourseEnrollmentService $enrollmentService
    ): JsonResponse {
        $company = OrgCompany::where('uid', $companyUid)->firstOrFail();
        $user = $request->user();

        try {
            $productIds = $revenueCat->purchasedProductIds((string) $user->id);
        } catch (\Throwable $e) {
            Log::error('PurchaseSync: error consultando RevenueCat', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'No pudimos verificar tus compras. Intenta de nuevo en unos minutos.',
            ], 503);
        }

        if (empty($productIds)) {
            return response()->json(['success' => true, 'courses' => [], 'new_enrollments' => 0]);
        }

        // El ID del producto de la tienda vive en revenuecat_entitlement_id
        $courses = OrgCourse::where('org_company_id', $company->id)
            ->whereIn('revenuecat_entitlement_id', $productIds)
            ->get(['id', 'uid', 'title']);

        $newEnrollments = 0;

        foreach ($courses as $course) {
            // Solo los cursos nuevos mandan correo; "Restaurar compras" no lo repite
            if ($enrollmentService->enrollAndNotify($user, $course, $company, 'revenuecat', true)) {
                $newEnrollments++;
            }
        }

        if ($newEnrollments > 0) {
            Log::info('PurchaseSync: cursos inscritos desde RevenueCat', [
                'user_id' => $user->id,
                'new_enrollments' => $newEnrollments,
            ]);
        }

        return response()->json([
            'success' => true,
            'courses' => $courses->pluck('uid'),
            'new_enrollments' => $newEnrollments,
        ]);
    }
}
