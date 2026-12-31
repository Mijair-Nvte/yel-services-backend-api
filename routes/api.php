<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\Allies\AllyController;
use App\Http\Controllers\Api\Allies\AllyRequestController;
use App\Http\Controllers\Api\Auth\ForgotPasswordController;
use App\Http\Controllers\Api\Auth\LoginController as AuthLoginController;
use App\Http\Controllers\Api\Auth\LogoutController as AuthLogoutController;
use App\Http\Controllers\Api\Auth\MeController as AuthMeController;
use App\Http\Controllers\Api\Auth\RegisterController;
use App\Http\Controllers\Api\Auth\ResetPasswordController;
use App\Http\Controllers\Api\Auth\VerifyOtpController;
use App\Http\Controllers\Api\Auth\VerifyResetCodeController;
use App\Http\Controllers\Api\ChatbotController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\CommissionController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\Events\EventCatalogController;
use App\Http\Controllers\Api\Events\EventRegistrationController;
use App\Http\Controllers\Api\FolderController;
use App\Http\Controllers\Api\LoanApplication\LoanApplicationController;
use App\Http\Controllers\Api\NoticeLevelController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OrgAreaController;
use App\Http\Controllers\Api\OrgAreaUserRoleController;
use App\Http\Controllers\Api\OrgCompanyController;
use App\Http\Controllers\Api\OrgCompanyInvitationController;
use App\Http\Controllers\Api\OrgCompanyLinkController;
use App\Http\Controllers\Api\OrgCompanyNoticeController;
use App\Http\Controllers\Api\OrgCompanyUserController;
use App\Http\Controllers\Api\OrgCourseContentController;
use App\Http\Controllers\Api\OrgCourseController;
use App\Http\Controllers\Api\OrgEventController;
use App\Http\Controllers\Api\OrgEventRegistrationController;
use App\Http\Controllers\Api\OrgInsuranceApplicationController;
use App\Http\Controllers\Api\OrgLoanApplicationController;
use App\Http\Controllers\Api\OrgPaymentLinkMappingController;
use App\Http\Controllers\Api\OrgPositionController;
use App\Http\Controllers\Api\OrgServiceController;
use App\Http\Controllers\Api\Partner\InvestorReady\ExternalPropertyController;
use App\Http\Controllers\Api\Partner\InvestorReady\InvestorCheckoutController;
use App\Http\Controllers\Api\Partner\InvestorReady\InvestorDashboardController;
use App\Http\Controllers\Api\Partner\InvestorReady\InvestorOrderController;
use App\Http\Controllers\Api\Partner\InvestorReady\InvestorReferralController;
use App\Http\Controllers\Api\Partner\InvestorReady\InvestorRegisterController;
use App\Http\Controllers\Api\Partner\InvestorReady\InvestorServiceController;
use App\Http\Controllers\Api\Partner\PartnerDashboardController;
use App\Http\Controllers\Api\Partner\PartnerSaleController;
use App\Http\Controllers\Api\SalesController;
use App\Http\Controllers\Api\Store\PublicOrgServiceController;
use App\Http\Controllers\Api\Store\StripeCheckoutController;
use App\Http\Controllers\Api\Webhooks\GoHighLevel\ContactWebhookController;
use App\Http\Controllers\Api\Webhooks\GoHighLevel\Events\MetaAdsEventWebhookController;
use App\Http\Controllers\Api\Webhooks\GoHighLevel\InsuranceWebhookController;
use App\Http\Controllers\Api\Webhooks\GoHighLevel\LoanWebhookController;
use App\Http\Controllers\Api\Yelpro\OrgEventYelProController;
use App\Http\Controllers\Api\Yelpro\YelproFolderController;
use App\Http\Controllers\GhlSyncController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    // 🔗 Webhooks
    Route::post('/webhooks/ghl', [WebhookController::class, 'handleGHL']);
    Route::post('/webhooks/ghl/service-form', [WebhookController::class, 'handleServiceForm']);

    Route::prefix('webhooks/ghl')->group(function () {

        Route::post('/contacts', [ContactWebhookController::class, 'handleContact']);

        // 🎫 Webhooks de Eventos (Meta Ads)
        Route::prefix('events')->group(function () {
            Route::post('/meta-ads', [MetaAdsEventWebhookController::class, 'handleRegistration']);
        });
    });

    Route::prefix('webhooks/ghl/status-updates')->group(function () {
        Route::post('/loans', [LoanWebhookController::class, 'updateStatus']);
        Route::post('/insurances', [InsuranceWebhookController::class, 'updateStatus']);
        // Route::post('/services', [ServiceWebhookController::class, 'updateStatus']);
    });

    // 🔓 Rutas Públicas
    Route::post('/register', RegisterController::class);
    Route::post('/login', AuthLoginController::class);
    Route::post('/login/verify', VerifyOtpController::class);
    Route::post('/auth/request-verification', App\Http\Controllers\Api\Auth\RequestVerificationController::class);
    Route::post('/auth/verify-registration', App\Http\Controllers\Api\Auth\VerifyRegistrationController::class);

    Route::post('/forgot-password', ForgotPasswordController::class);
    Route::post('/forgot-password/verify', VerifyResetCodeController::class);
    Route::post('/reset-password', ResetPasswordController::class);

    // ruta de la tienda donde se mostraran los servicios
    Route::get('/public/org-companies/{uid}/services', [PublicOrgServiceController::class, 'index']);
    Route::get('/public/org-companies/{uid}/validate-referral/{code}', [PublicOrgServiceController::class, 'validateReferral']);

    // 🛍️ Tienda (yel-market)
    Route::prefix('marketplace/{companyUid}')->group(base_path('routes/api/marketplace.php'));

    Route::get('/realtor/auto-complete', [\App\Http\Controllers\Api\Partner\InvestorReady\ExternalPropertyController::class, 'autoComplete']);

    // 🚪 Ruta pública para validar el Enlace Mágico del evento, marcar asistencia y redirigir al Meet
    Route::get('/events/access/{registrationUid}', [EventRegistrationController::class, 'access']);

    // ruta para iniciar sesion de pago
    // routes/api.php
    Route::post('/public/org-companies/{uid}/checkout/create-session', [StripeCheckoutController::class, 'createSession']);

    Route::get('/org-invitations/{token}', [OrgCompanyInvitationController::class, 'show']);
    Route::post('/org-invitations/{token}/accept', [OrgCompanyInvitationController::class, 'accept']);

    // 📄 Documentos (públicos)
    Route::get('/documents/{uid}/view', [DocumentController::class, 'view']);
    Route::get('/documents/{uid}/download', [DocumentController::class, 'download']);

    // ========================================================================
    // 🔌 INTEGRACIONES EXTERNAS (OAuth)
    // ========================================================================
    Route::prefix('integrations/facebook')->group(function () {
        // Genera la URL para ir a Facebook (El frontend llamará a esta ruta)
        Route::get('/redirect', [\App\Http\Controllers\Api\Integrations\FacebookIntegrationController::class, 'redirectToFacebook']);
        // Recibe la respuesta directa desde los servidores de Meta
        Route::get('/callback', [\App\Http\Controllers\Api\Integrations\FacebookIntegrationController::class, 'handleFacebookCallback']);
    });

    // ========================================================================
    // 🎓 ACADEMIA / PORTAL DE APRENDIZAJE (Rutas Públicas)
    // ========================================================================
    Route::prefix('academy/companies/{companyUid}/courses')->group(function () {
        // Catálogo de cursos disponibles
        Route::get('/', [\App\Http\Controllers\Api\Academy\CourseCatalogController::class, 'index']);

        // Detalle del curso (módulos y lecciones)
        Route::get('/{courseUid}', [\App\Http\Controllers\Api\Academy\CourseCatalogController::class, 'show']);
    });

    // 🔒 Rutas Protegidas
    Route::middleware('auth:sanctum')->group(function () {

        Route::post('/broadcasting/auth', function (\Illuminate\Http\Request $request) {
            return \Illuminate\Support\Facades\Broadcast::auth($request);
        });

        Route::get('/me', AuthMeController::class);

        Route::post('/logout', AuthLogoutController::class);

        // 👤 Account
        Route::get('/account', [AccountController::class, 'show']);
        Route::put('/account', [AccountController::class, 'update']);
        Route::post('/account/avatar', [AccountController::class, 'uploadAvatar']);

        Route::delete('/account', [AccountController::class, 'destroy']);

        // ☁️ ALMACENAMIENTO GLOBAL (R2)
        Route::post('/storage/presign', [\App\Http\Controllers\Api\Common\CloudStorageController::class, 'presign']);

        // 🏢 Compañías (Nivel General - Todos pueden listar las suyas y crear nuevas)
        Route::get('/org-companies', [OrgCompanyController::class, 'index']);
        Route::post('/org-companies', [OrgCompanyController::class, 'store']);
        Route::get('/org-companies/{uid}', [OrgCompanyController::class, 'show']);

        // ========================================================================
        // 🚀 RUTAS CONTEXTUALES DE LA COMPAÑÍA (Requieren permisos de Spatie)
        // ========================================================================
        Route::prefix('org-companies/{uid}')->middleware([\App\Http\Middleware\SetTenantContext::class])->group(function () {

            Route::get('/my-permissions', function (string $uid) {
                $user = auth()->user();

                // 1. Buscamos la compañía para saber quién es el dueño
                $company = \App\Models\OrgCompany::where('uid', $uid)->first();

                // 2. Verificamos si el usuario actual es el dueño
                $isOwner = $company && $company->owner_id === $user->id;

                // Gracias a tu SetTenantContext, Spatie ya está filtrando por esta empresa
                return response()->json([
                    'is_owner' => $isOwner, // ✅ Pasamos esta nueva bandera al frontend
                    'roles' => $user->getRoleNames(),
                    'permissions' => $user->getAllPermissions()->pluck('name'),
                ]);
            });

            // ==========================================
            // 👑 CONFIGURACIÓN RAÍZ DE LA COMPAÑÍA (Lógica de seguridad en el Controlador)
            // ==========================================
            // Estas rutas NO llevan middleware 'can' porque validaremos al 'Owner' internamente
            Route::put('/', [OrgCompanyController::class, 'update']);
            Route::delete('/', [OrgCompanyController::class, 'destroy']);

            // 📊 Dashboard
            Route::get('/dashboard', [DashboardController::class, 'overview'])->middleware('can:view_dashboard');

            Route::get('/reporting/contacts', [\App\Http\Controllers\Api\ReportingController::class, 'contacts'])->middleware('can:view_dashboard');
            Route::get('/reporting/events', [\App\Http\Controllers\Api\ReportingController::class, 'events'])->middleware('can:view_dashboard');
            Route::get('/reporting/sales', [\App\Http\Controllers\Api\ReportingController::class, 'sales'])->middleware('can:view_dashboard');
            Route::get('/reporting/loans', [\App\Http\Controllers\Api\ReportingController::class, 'loans'])->middleware('can:view_dashboard');
            Route::get('/reporting/insurance', [\App\Http\Controllers\Api\ReportingController::class, 'insurance'])->middleware('can:view_dashboard');
            Route::get('/reporting/registrations', [\App\Http\Controllers\Api\ReportingController::class, 'registrations'])->middleware('can:view_dashboard');
            Route::get('/reporting/ai-insights', [\App\Http\Controllers\Api\ReportingController::class, 'generateAiInsights'])->middleware('can:view_dashboard');

            // 📖 Directorio Público (Solo requiere estar en la compañía) se usara para consultas directa a usuario
            Route::get('/directory', [OrgCompanyUserController::class, 'directory']);

            // Metodo para ver las posiciones
            Route::get('/positions', [OrgPositionController::class, 'index']);

            // 👥 Comunidad (administración)
            Route::prefix('community')->group(function () {
                Route::middleware('can:view_community')->group(function () {
                    Route::get('/groups', [\App\Http\Controllers\Api\Community\Admin\AdminGroupController::class, 'index']);
                    Route::get('/groups/{groupUid}', [\App\Http\Controllers\Api\Community\Admin\AdminGroupController::class, 'show']);
                    Route::get('/groups/{groupUid}/members', [\App\Http\Controllers\Api\Community\Admin\AdminMemberController::class, 'index']);
                    Route::get('/groups/{groupUid}/posts', [\App\Http\Controllers\Api\Community\Admin\AdminPostController::class, 'index']);
                    Route::get('/posts/{postUid}/comments', [\App\Http\Controllers\Api\Community\Admin\AdminPostController::class, 'comments']);
                    Route::get('/groups/{groupUid}/reports', [\App\Http\Controllers\Api\Community\Admin\AdminReportController::class, 'index']);
                    Route::get('/banned-words', [\App\Http\Controllers\Api\Community\Admin\AdminBannedWordController::class, 'index']);
                });

                Route::middleware('can:manage_community')->group(function () {
                    // Filtro de palabras ofensivas
                    Route::post('/banned-words', [\App\Http\Controllers\Api\Community\Admin\AdminBannedWordController::class, 'store']);
                    Route::delete('/banned-words/{wordId}', [\App\Http\Controllers\Api\Community\Admin\AdminBannedWordController::class, 'destroy'])->whereNumber('wordId');

                    Route::controller(\App\Http\Controllers\Api\Community\Admin\AdminGroupController::class)->group(function () {
                        Route::post('/groups', 'store');
                        Route::put('/groups/{groupUid}', 'update');
                        Route::delete('/groups/{groupUid}', 'destroy');
                        Route::post('/groups/{groupUid}/media', 'presign');
                        Route::put('/groups/{groupUid}/cover', 'cover');
                    });

                    Route::controller(\App\Http\Controllers\Api\Community\Admin\AdminMemberController::class)->group(function () {
                        Route::post('/groups/{groupUid}/members', 'store');
                        Route::put('/groups/{groupUid}/members/{memberId}', 'update')->whereNumber('memberId');
                        Route::post('/groups/{groupUid}/members/{memberId}/{action}', 'action')
                            ->whereNumber('memberId')
                            ->whereIn('action', ['approve', 'reject', 'remove', 'ban', 'unban']);
                    });

                    Route::post('/groups/{groupUid}/reports/{reportId}/dismiss', [\App\Http\Controllers\Api\Community\Admin\AdminReportController::class, 'dismiss'])->whereNumber('reportId');

                    Route::controller(\App\Http\Controllers\Api\Community\Admin\AdminPostController::class)->group(function () {
                        Route::post('/groups/{groupUid}/posts', 'store');
                        Route::put('/posts/{postUid}', 'update');
                        Route::delete('/posts/{postUid}', 'destroy');
                        Route::post('/posts/{postUid}/comments', 'storeComment');
                        Route::put('/comments/{commentUid}', 'updateComment');
                        Route::delete('/comments/{commentUid}', 'destroyComment');
                    });
                });
            });

            // 👁️ Ver Usuarios (Settings)
            Route::middleware('can:view_users')->group(function () {
                Route::get('/users', [OrgCompanyUserController::class, 'index']);
                Route::get('/users/{id}', [OrgCompanyUserController::class, 'show']);
            });

            // ⚙️ Administrar Usuarios (Settings)
            Route::middleware('can:manage_users')->group(function () {
                Route::post('/invitations', [OrgCompanyInvitationController::class, 'store']);
                Route::put('/users/{id}', [OrgCompanyUserController::class, 'update']);
                Route::delete('/users/{id}', [OrgCompanyUserController::class, 'destroy']);
            });

            // 💰 VENTAS: todas, con o sin vendedor
            Route::prefix('sales')->controller(SalesController::class)->group(function () {
                Route::middleware('can:view_sales')->group(function () {
                    Route::get('/', 'index');
                    Route::get('/summary', 'summary');
                    Route::get('/options', 'options');
                });
                Route::middleware('can:manage_sales')->group(function () {
                    Route::get('/export', 'export');
                    Route::get('/{saleId}/commission-preview', 'commissionPreview')->whereNumber('saleId');
                    Route::put('/{saleId}', 'update')->whereNumber('saleId');
                    Route::delete('/{saleId}', 'destroy')->whereNumber('saleId');
                });
            });

            // 🤝 COMISIONES: las mismas ventas, vistas como pagos a vendedores
            Route::prefix('commissions')->controller(CommissionController::class)->group(function () {
                Route::middleware('can:view_sales')->group(function () {
                    Route::get('/', 'index');
                    Route::get('/summary', 'summary');
                    Route::get('/top-sellers', 'topSellers');
                });
                Route::middleware('can:manage_sales')->group(function () {
                    Route::get('/export', 'export');
                    Route::post('/pay', 'pay');
                    Route::post('/schedule', 'schedule');
                    Route::patch('/{saleId}', 'update')->whereNumber('saleId');
                });
            });

            // 🤝 ALIADOS: empresas externas que se ofrecen en la tienda y sus solicitudes
            Route::middleware('can:view_allies')->group(function () {
                Route::get('/allies', [AllyController::class, 'index']);
                Route::get('/ally-requests', [AllyRequestController::class, 'index']);
            });
            Route::middleware('can:manage_allies')->group(function () {
                Route::get('/allies/recipients', [AllyController::class, 'recipients']);
                Route::post('/allies', [AllyController::class, 'store']);
                Route::put('/allies/{allyUid}', [AllyController::class, 'update']);
                Route::post('/allies/{allyUid}/logo', [AllyController::class, 'updateLogo']);
                Route::delete('/allies/{allyUid}/logo', [AllyController::class, 'destroyLogo']);
                Route::patch('/ally-requests/{requestUid}', [AllyRequestController::class, 'update']);
            });

            // 🔗 Payment Links GHL (Dentro de Route::prefix('org-companies/{uid}'))
            Route::group([], function () {
                // Ver Mapeos
                Route::get('/payment-link-mappings', [OrgPaymentLinkMappingController::class, 'index'])->middleware('can:view_payment_links');

                // Gestionar Mapeos
                Route::middleware('can:manage_payment_links')->group(function () {
                    Route::post('/payment-link-mappings', [OrgPaymentLinkMappingController::class, 'store']);
                    Route::put('/payment-link-mappings/{mappingUid}', [OrgPaymentLinkMappingController::class, 'update']);
                    Route::delete('/payment-link-mappings/{mappingUid}', [OrgPaymentLinkMappingController::class, 'destroy']);
                });
            });

            // Agrupamos bajo el prefijo /modules para que las URLs queden:
            // GET /api/v1/org-companies/{uid}/modules/{moduleName}/settings
            Route::prefix('modules/{moduleName}')->group(function () {
                Route::get('/settings', [\App\Http\Controllers\Api\OrgModuleSettingController::class, 'show']);
                Route::put('/settings', [\App\Http\Controllers\Api\OrgModuleSettingController::class, 'update']);

            });
            // ==========================================
            // 📦 SYNC GHL CONTACTOSh
            // ==========================================
            Route::post('/ghl/sync-historical', [GhlSyncController::class, 'startSync']);

            // ==========================================
            // 📦 SERVICIOS / STRIPE PRODUCTS
            // ==========================================
            Route::group([], function () {
                // Ver Servicios
                Route::get('/services', [OrgServiceController::class, 'index'])->middleware('can:view_services');

                // Gestionar Servicios
                Route::middleware('can:manage_services')->group(function () {
                    Route::post('/services', [OrgServiceController::class, 'store']);
                    Route::put('/services/{serviceUid}', [OrgServiceController::class, 'update']);
                    Route::delete('/services/{serviceUid}', [OrgServiceController::class, 'destroy']);
                });
            });

            Route::get('/events/my-registrations', [EventRegistrationController::class, 'myRegistrations']);

            // 📅 EVENTOS / CALENDARIO (Bloque Unificado)
            Route::group([], function () {
                // Ver Calendario
                Route::middleware('can:view_calendar')->group(function () {
                    Route::get('/events', [OrgEventController::class, 'index']);
                    Route::get('/events/{eventUid}', [OrgEventController::class, 'show']);
                    Route::get('/events/{eventUid}/registrations', [OrgEventController::class, 'registrations']);
                });

                // Gestionar Calendario
                Route::middleware('can:manage_calendar')->group(function () {
                    Route::post('/events', [OrgEventController::class, 'store']);
                    Route::put('/events/{eventUid}', [OrgEventController::class, 'update']);
                    Route::delete('/events/{eventUid}', [OrgEventController::class, 'destroy']);

                    Route::post('/events/{eventUid}/registrations/import', [OrgEventRegistrationController::class, 'import']);

                    Route::delete('/events/{eventUid}/registrations/{registrationUid}', [OrgEventRegistrationController::class, 'destroy']);

                    Route::put('/events/{eventUid}/registrations/{registrationUid}/contact-status', [OrgEventRegistrationController::class, 'updateContactStatus']);

                    Route::post('/events/{eventUid}/registrations/export-pdf', [OrgEventRegistrationController::class, 'exportPdf']);
                    Route::post('/events/{eventUid}/registrations/export-excel', [OrgEventRegistrationController::class, 'exportExcel']);
                    Route::post('/events/{eventUid}/sync-ghl-workflows', [OrgEventRegistrationController::class, 'syncGhlWorkflows']);

                });
            });

            // 📢 AVISOS / NOTICES (BLOQUE UNIFICADO)
            Route::group([], function () {
                // Ver Avisos
                Route::middleware('can:view_notices')->group(function () {
                    Route::get('/notices', [OrgCompanyNoticeController::class, 'index']);
                    Route::get('/notices/{noticeUid}', [OrgCompanyNoticeController::class, 'show']);
                    Route::get('/areas/{areaUid}/notices', [OrgCompanyNoticeController::class, 'indexArea']);
                });

                // Gestionar Avisos
                Route::middleware('can:manage_notices')->group(function () {
                    Route::post('/notices', [OrgCompanyNoticeController::class, 'store']);
                    Route::put('/notices/{noticeUid}', [OrgCompanyNoticeController::class, 'update']);
                    Route::delete('/notices/{noticeUid}', [OrgCompanyNoticeController::class, 'destroy']);
                    Route::post('/notices/{noticeUid}/pin', [OrgCompanyNoticeController::class, 'pin']);
                    Route::post('/notices/{noticeUid}/unpin', [OrgCompanyNoticeController::class, 'unpin']);
                });
            });

            // ==========================================
            // 📊 PROYECTOS / PROJECTS
            // ==========================================
            Route::group([], function () {
                // Ver Proyectos
                Route::middleware('can:view_projects')->group(function () {
                    Route::get('/projects', [\App\Http\Controllers\Api\OrgProjectController::class, 'index']);
                    Route::get('/projects/{projectUid}', [\App\Http\Controllers\Api\OrgProjectController::class, 'show']);
                });

                // Gestionar Proyectos
                Route::middleware('can:manage_projects')->group(function () {
                    Route::post('/projects', [\App\Http\Controllers\Api\OrgProjectController::class, 'store']);
                    Route::put('/projects/{projectUid}', [\App\Http\Controllers\Api\OrgProjectController::class, 'update']);
                    Route::delete('/projects/{projectUid}', [\App\Http\Controllers\Api\OrgProjectController::class, 'destroy']);
                });
            });

            // ==========================================
            // 📊 TAREAS DE PROYECTOS / PROJECT TASKS
            // ==========================================
            Route::prefix('projects/{projectUid}')->group(function () {
                Route::get('/tasks', [\App\Http\Controllers\Api\OrgProjectTaskController::class, 'index']);
                Route::post('/tasks', [\App\Http\Controllers\Api\OrgProjectTaskController::class, 'store']);
                Route::put('/tasks/{taskUid}', [\App\Http\Controllers\Api\OrgProjectTaskController::class, 'update']);
                Route::delete('/tasks/{taskUid}', [\App\Http\Controllers\Api\OrgProjectTaskController::class, 'destroy']);
            });

            // ==========================================
            // 🌐 ENLACES DE LA COMPAÑÍA (Link Block)
            // ==========================================
            Route::group([], function () {
                // Ver Enlaces
                Route::middleware('can:view_company_links')->group(function () {
                    Route::get('/links', [OrgCompanyLinkController::class, 'index']);
                    Route::get('/links/{linkUid}', [OrgCompanyLinkController::class, 'show']);
                });

                // Gestionar Enlaces
                Route::middleware('can:manage_company_links')->group(function () {
                    Route::post('/links', [OrgCompanyLinkController::class, 'store']);
                    Route::put('/links/{linkUid}', [OrgCompanyLinkController::class, 'update']);
                    Route::delete('/links/{linkUid}', [OrgCompanyLinkController::class, 'destroy']);
                });
            });

            // 🧩 ÁREAS / DEPARTAMENTOS (Bloque Unificado)
            Route::group([], function () {
                // Ver Áreas
                Route::middleware('can:view_areas')->group(function () {
                    Route::get('/areas', [OrgAreaController::class, 'index']);
                    Route::get('/areas/{areaUid}', [OrgAreaController::class, 'show']);
                    Route::get('/areas/{areaUid}/team', [OrgAreaUserRoleController::class, 'byArea'])->middleware('can:view_users');
                    Route::get('/areas/{areaUid}/notices', [OrgCompanyNoticeController::class, 'indexArea'])->middleware('can:view_notices');
                });

                // Gestionar Áreas
                Route::middleware('can:manage_areas')->group(function () {
                    Route::post('/areas', [OrgAreaController::class, 'store']);
                    Route::put('/areas/{areaUid}', [OrgAreaController::class, 'update']);
                    Route::delete('/areas/{areaUid}', [OrgAreaController::class, 'destroy']);

                    Route::post('/area-assignments', [OrgAreaUserRoleController::class, 'store']);
                    Route::delete('/area-assignments/{id}', [OrgAreaUserRoleController::class, 'destroy']);
                });
            });

            // 💬 Chat (Bloque Unificado y Protegido)
            Route::group([], function () {
                Route::get('/chats', [ChatController::class, 'index']);
                Route::get('/chats/group', [ChatController::class, 'getOrCreateGroup']);
                Route::get('/chats/direct/{userId}', [ChatController::class, 'getOrCreateDirect']);
                Route::post('/chats/{conversationId}/messages', [ChatController::class, 'sendMessage']);
                Route::post('/chats/{conversationId}/read', [ChatController::class, 'markAsRead']);
                Route::delete('/chats/{conversationId}/clear', [ChatController::class, 'clearConversation']);
                Route::put('/messages/{messageId}', [ChatController::class, 'updateMessage']);
                Route::delete('/messages/{messageId}', [ChatController::class, 'deleteMessage']);
            });

            // ==========================================
            // 📁 CARPETAS Y DOCUMENTOS (NUEVO BLOQUE)
            // ==========================================
            Route::group([], function () {
                Route::middleware('can:view_documents')->group(function () {
                    Route::get('/folders', [FolderController::class, 'index']);
                    Route::get('/folders/{folder}/children', [FolderController::class, 'children']);
                    Route::get('/folders/{folderUid}/documents', [DocumentController::class, 'byFolder']);
                    Route::get('/documents/{documentUid}', [DocumentController::class, 'show']);
                });

                Route::middleware('can:manage_documents')->group(function () {
                    Route::post('/folders', [FolderController::class, 'store']);
                    Route::put('/folders/{folder}', [FolderController::class, 'update']);
                    Route::delete('/folders/{folder}', [FolderController::class, 'destroy']);
                    Route::post('/folders/{folderUid}/compartir', [FolderController::class, 'compartir']);
                    Route::put('/folders/{folderUid}/platforms', [FolderController::class, 'updatePlatforms']);

                    Route::post('/documents', [DocumentController::class, 'store']);
                    Route::delete('/documents/{documentUid}', [DocumentController::class, 'destroy']);
                    Route::post('/documents/presign', [DocumentController::class, 'presign']);
                    Route::post('/documents/confirm', [DocumentController::class, 'confirm']);
                });
            });

            // ==========================================
            // ⏱️ TIME TRACKING
            // ==========================================
            Route::group([], function () {
                // Estas rutas son de uso personal para cada usuario, no requieren un permiso de "manage" o "view" global
                Route::get('/time-tracking/status', [\App\Http\Controllers\Api\OrgTimeTrackingController::class, 'currentStatus']);
                Route::post('/time-tracking/check-in', [\App\Http\Controllers\Api\OrgTimeTrackingController::class, 'checkIn']);
                Route::post('/time-tracking/check-out', [\App\Http\Controllers\Api\OrgTimeTrackingController::class, 'checkOut']);

                Route::get('/time-tracking', [\App\Http\Controllers\Api\OrgTimeTrackingController::class, 'index'])->middleware('can:view_time_tracking');
            });

            // ==========================================
            // 🛡️ SEGUROS / INSURANCE (Admin Module)
            // ==========================================
            Route::group([], function () {
                // Ver Solicitudes
                Route::middleware('can:view_insurance')->group(function () {
                    Route::get('/insurance-applications', [OrgInsuranceApplicationController::class, 'index']);
                    Route::get('/insurance-applications/{applicationUid}', [OrgInsuranceApplicationController::class, 'show']);
                });

                // Gestionar Solicitudes
                Route::middleware('can:manage_insurance')->group(function () {
                    Route::put('/insurance-applications/{applicationUid}', [OrgInsuranceApplicationController::class, 'update']);
                    Route::delete('/insurance-applications/{applicationUid}', [OrgInsuranceApplicationController::class, 'destroy']);
                });
            });

            // ==========================================
            // 💵 PRÉSTAMOS / LOANS (Admin Module)
            // ==========================================

            Route::group([], function () {
                // Ver Solicitudes
                Route::middleware('can:view_loan')->group(function () {
                    Route::get('/loan-applications', [OrgLoanApplicationController::class, 'index']);
                    Route::get('/loan-applications/{applicationUid}', [OrgLoanApplicationController::class, 'show']);
                });

                // Gestionar Solicitudes
                Route::middleware('can:manage_loan')->group(function () {
                    Route::put('/loan-applications/{applicationUid}', [OrgLoanApplicationController::class, 'update']);
                    Route::delete('/loan-applications/{applicationUid}', [OrgLoanApplicationController::class, 'destroy']);
                });
            });

            // ==========================================
            // 🏠 INVESTOR READY (ADMIN MODULE)
            // ==========================================
            Route::group([], function () {
                // Configuración de Tiers/Niveles (Start, Plus, Elite)
                Route::get('/investor-tiers', [\App\Http\Controllers\Api\OrgInvestorTierController::class, 'index']);

                Route::middleware('can:manage_investors')->group(function () {
                    Route::post('/investor-tiers', [\App\Http\Controllers\Api\OrgInvestorTierController::class, 'store']);
                    Route::put('/investor-tiers/{tierUid}', [\App\Http\Controllers\Api\OrgInvestorTierController::class, 'update']);
                    Route::delete('/investor-tiers/{tierUid}', [\App\Http\Controllers\Api\OrgInvestorTierController::class, 'destroy']);
                });

                // Gestión de Propiedades de los Inversionistas
                Route::get('/properties', [\App\Http\Controllers\Api\OrgPropertyController::class, 'index']);

                Route::middleware('can:manage_investors')->group(function () {
                    Route::post('/properties', [\App\Http\Controllers\Api\OrgPropertyController::class, 'store']);
                    Route::put('/properties/{propertyUid}', [\App\Http\Controllers\Api\OrgPropertyController::class, 'update']);
                    Route::delete('/properties/{propertyUid}', [\App\Http\Controllers\Api\OrgPropertyController::class, 'destroy']);
                });
            });

            // ==========================================
            // 📝 PRÉSTAMOS / LOAN APPLICATIONS (User Flow)
            // ==========================================
            Route::group([], function () {
                // Obtener o inicializar la solicitud del usuario logueado
                Route::get('/loans/my-application', [LoanApplicationController::class, 'myApplication']);

                // Guardar progreso de una sección específica (requiere el UID de la solicitud)
                Route::post('/loans/{loanUid}/sections', [LoanApplicationController::class, 'saveSection']);
            });

            // ==========================================
            // 🤝 ADMINISTRACIÓN DE PARTNERS (Admin Module)
            // ==========================================
            Route::prefix('partners')->group(function () {
                // Filtros: ?type=internal|external, ?status=, ?search=, ?page=
                Route::get('/', [\App\Http\Controllers\Api\OrgPartnerAdminController::class, 'index'])->middleware('can:view_sales');

                Route::middleware('can:manage_sales')->group(function () {
                    Route::get('/candidates', [\App\Http\Controllers\Api\OrgPartnerAdminController::class, 'candidates']);
                    Route::post('/internal', [\App\Http\Controllers\Api\OrgPartnerAdminController::class, 'storeInternal']);

                    Route::whereNumber('partnerId')->group(function () {
                        // El detalle incluye datos fiscales.
                        Route::get('/{partnerId}', [\App\Http\Controllers\Api\OrgPartnerAdminController::class, 'show']);
                        Route::patch('/{partnerId}', [\App\Http\Controllers\Api\OrgPartnerAdminController::class, 'update']);
                        Route::post('/{partnerId}/approve', [\App\Http\Controllers\Api\OrgPartnerAdminController::class, 'approve']);
                        Route::post('/{partnerId}/reject', [\App\Http\Controllers\Api\OrgPartnerAdminController::class, 'reject']);
                    });
                });
            });

            // 🤝 PARTNERS (Opt-in Program) - NUEVA RUTA

            Route::get('/partner-program/status', [\App\Http\Controllers\Api\Partner\PartnerOptInController::class, 'status']);
            Route::post('/partner-program/join', [\App\Http\Controllers\Api\Partner\PartnerOptInController::class, 'join']);
            Route::post('partner/sales/export-pdf', [PartnerSaleController::class, 'exportPdf']);

            // ==========================================
            // 🛠️ ÓRDENES DE SERVICIO (OPERACIONES / KANBAN)
            // ==========================================
            Route::group([], function () {
                // Ver y listar órdenes
                Route::get('/service-orders', [\App\Http\Controllers\Api\OrgServiceOrderController::class, 'index']);
                Route::get('/service-orders/{orderUid}', [\App\Http\Controllers\Api\OrgServiceOrderController::class, 'show']);

                // Gestionar (Actualizar pipeline, asignar equipo, etc.)
                Route::put('/service-orders/{orderUid}', [\App\Http\Controllers\Api\OrgServiceOrderController::class, 'update']);
                Route::delete('/service-orders/{orderUid}', [\App\Http\Controllers\Api\OrgServiceOrderController::class, 'destroy']);
            });

            // ==========================================
            // 👥 CLIENTES / CUSTOMERS
            // ==========================================
            Route::group([], function () {
                // Ver Clientes
                Route::middleware('can:view_customers')->group(function () {
                    Route::get('/customers', [\App\Http\Controllers\Api\OrgCustomerController::class, 'index']);
                    Route::get('/customers/{customerUid}', [\App\Http\Controllers\Api\OrgCustomerController::class, 'show']);

                    // 👉 Asegúrate de incluir "/customers/" al inicio de estas rutas
                    Route::get('/customers/{customerUid}/loans', [\App\Http\Controllers\Api\OrgCustomerController::class, 'getLoans']);
                    Route::get('/customers/{customerUid}/insurances', [\App\Http\Controllers\Api\OrgCustomerController::class, 'getInsurances']);
                    Route::get('/customers/{customerUid}/events', [\App\Http\Controllers\Api\OrgCustomerController::class, 'getEvents']);
                    Route::get('/customers/{customerUid}/service-orders', [\App\Http\Controllers\Api\OrgCustomerController::class, 'getServiceOrders']);
                });

                // Gestionar Clientes
                Route::middleware('can:manage_customers')->group(function () {
                    Route::post('/customers', [\App\Http\Controllers\Api\OrgCustomerController::class, 'store']);
                    Route::put('/customers/{customerUid}', [\App\Http\Controllers\Api\OrgCustomerController::class, 'update']);
                    Route::delete('/customers/{customerUid}', [\App\Http\Controllers\Api\OrgCustomerController::class, 'destroy']);
                });
            });

            // ==========================================
            // 📚 CURSOS / LMS COURSES
            // ==========================================
            Route::group([], function () {
                // Ver Cursos
                Route::get('/courses', [OrgCourseController::class, 'index'])->middleware('can:view_courses');
                Route::get('/courses/{courseUid}', [OrgCourseController::class, 'show'])->middleware('can:view_courses');
                Route::get('/courses/{course_uid}/students', [OrgCourseController::class, 'getEnrolledStudents'])->middleware('can:view_courses');
                // Gestionar Cursos (Configuración general y subida de portadas/previews públicas)
                Route::middleware('can:manage_courses')->group(function () {
                    Route::post('/courses/presign', [OrgCourseController::class, 'presign']);
                    Route::post('/courses/confirm', [OrgCourseController::class, 'confirm']);
                    Route::post('/courses', [OrgCourseController::class, 'store']);
                    Route::put('/courses/{courseUid}', [OrgCourseController::class, 'update']);
                    Route::delete('/courses/{courseUid}', [OrgCourseController::class, 'destroy']);
                });

                // ==========================================
                // 📂 MÓDULOS Y LECCIONES (Estructura del Curso)
                // ==========================================
                Route::prefix('courses/{courseUid}')->middleware('can:view_courses')->group(function () {
                    // Árbol completo (Módulos con sus lecciones)
                    Route::get('/content', [OrgCourseContentController::class, 'index']);
                });

                Route::prefix('courses/{courseUid}')->middleware('can:manage_courses')->group(function () {
                    // Módulos
                    Route::post('/modules', [OrgCourseContentController::class, 'storeModule']);
                    Route::put('/modules/reorder', [OrgCourseContentController::class, 'reorderModules']);
                    Route::put('/modules/{moduleUid}', [OrgCourseContentController::class, 'updateModule']);
                    Route::delete('/modules/{moduleUid}', [OrgCourseContentController::class, 'destroyModule']);

                    // Lecciones (Pre-firma para video en BUCKET PRIVADO y creación)
                    Route::post('/lessons/presign', [OrgCourseContentController::class, 'presignLessonVideo']);
                    Route::post('/modules/{moduleUid}/lessons', [OrgCourseContentController::class, 'storeLesson']);
                    Route::put('/modules/{moduleUid}/lessons/reorder', [OrgCourseContentController::class, 'reorderLessons']);
                    Route::put('/modules/{moduleUid}/lessons/{lessonUid}', [OrgCourseContentController::class, 'updateLesson']);
                    Route::delete('/modules/{moduleUid}/lessons/{lessonUid}', [OrgCourseContentController::class, 'destroyLesson']);

                    Route::post('/resources/presign', [OrgCourseContentController::class, 'presignResource']);
                    Route::post('/resources', [OrgCourseContentController::class, 'storeResource']);
                    Route::delete('/resources/{resourceUid}', [OrgCourseContentController::class, 'destroyResource']);
                    Route::post('/enrollments/import', [OrgCourseController::class, 'importSubscribers']);

                });
            });

            // ==========================================
            // 📊 INTEGRACIONES: META (Páginas y Analítica)
            // ==========================================
            Route::prefix('integrations/meta')->group(function () {
                Route::get('/pages', [\App\Http\Controllers\Api\Integrations\MetaIntegrationController::class, 'getPages']);
                Route::get('/analytics/posts', [\App\Http\Controllers\Api\Integrations\MetaAnalyticsController::class, 'getPostsAndReels']);
                Route::get('/analytics/audience', [\App\Http\Controllers\Api\Integrations\MetaAnalyticsController::class, 'getAudienceDemographics']);
            });

        });

        // ==========================================
        // 🎓 ACADEMIA / PORTAL DE APRENDIZAJE (App Móvil y Web)
        // ==========================================
        Route::prefix('academy/companies/{companyUid}')->group(function () {

            Route::prefix('courses')->group(function () {

                // Inscripción gratuita al curso
                Route::post('/{courseUid}/enroll', [\App\Http\Controllers\Api\Academy\CourseCatalogController::class, 'enroll']);
                Route::post('/{courseUid}/checkout', [\App\Http\Controllers\Api\Academy\CourseCheckoutController::class, 'createSession']);
            });

            Route::prefix('my-courses')->group(function () {
                // Listar cursos comprados/inscritos
                Route::get('/', [\App\Http\Controllers\Api\Academy\MyCourseController::class, 'index']);
                // Detalle completo del curso (Reproductor)
                Route::get('/{courseUid}', [\App\Http\Controllers\Api\Academy\MyCourseController::class, 'show']);
                Route::post('/{courseUid}/lessons/{lessonUid}/toggle-completion', [\App\Http\Controllers\Api\Academy\MyCourseController::class, 'toggleLessonCompletion']);
            });

            // 📂 Recursos compartidos con Créalo (solo lectura)
            Route::prefix('resources')->group(function () {
                Route::get('/', [\App\Http\Controllers\Api\Academy\AcademyResourceController::class, 'index']);
                Route::get('/folders/{folderUid}', [\App\Http\Controllers\Api\Academy\AcademyResourceController::class, 'show']);
                Route::get('/documents/{documentUid}/link', [\App\Http\Controllers\Api\Academy\AcademyResourceController::class, 'link']);
            });

            // 👥 Comunidad (basta con tener cuenta en la empresa)
            Route::prefix('community')->middleware(\App\Http\Middleware\EnsureCommunityAccess::class)->group(function () {
                Route::controller(\App\Http\Controllers\Api\Community\GroupController::class)->group(function () {
                    Route::get('/groups', 'index');
                    Route::get('/groups/{groupUid}', 'show');
                    Route::post('/groups/{groupUid}/join', 'join')->middleware('throttle:10,1,community-join');
                    Route::post('/groups/{groupUid}/leave', 'leave');
                    Route::post('/groups/{groupUid}/read', 'read');
                });

                Route::controller(\App\Http\Controllers\Api\Community\PostController::class)->group(function () {
                    Route::get('/groups/{groupUid}/posts', 'index');
                    Route::post('/groups/{groupUid}/posts', 'store')->middleware('throttle:10,1,community-post');
                    Route::post('/groups/{groupUid}/media', 'presign')->middleware('throttle:40,1,community-media');
                    Route::get('/posts/{postUid}', 'show');
                    Route::delete('/posts/{postUid}', 'destroy');
                    Route::put('/posts/{postUid}/like', 'like')->middleware('throttle:60,1,community-like');
                    Route::delete('/posts/{postUid}/like', 'unlike')->middleware('throttle:60,1,community-like');
                });

                Route::controller(\App\Http\Controllers\Api\Community\SafetyController::class)->group(function () {
                    Route::post('/{type}/{contentUid}/report', 'report')->whereIn('type', ['posts', 'comments'])->middleware('throttle:10,1,community-report');
                    Route::post('/{type}/{contentUid}/block-author', 'block')->whereIn('type', ['posts', 'comments']);
                    Route::get('/blocks', 'blocks');
                    Route::delete('/blocks/{blockId}', 'unblock')->whereNumber('blockId');
                });

                Route::controller(\App\Http\Controllers\Api\Community\CommentController::class)->group(function () {
                    Route::get('/posts/{postUid}/comments', 'index');
                    Route::post('/posts/{postUid}/comments', 'store')->middleware('throttle:20,1,community-comment');
                    Route::delete('/comments/{commentUid}', 'destroy');
                    Route::put('/comments/{commentUid}/like', 'like')->middleware('throttle:60,1,community-like');
                    Route::delete('/comments/{commentUid}/like', 'unlike')->middleware('throttle:60,1,community-like');
                });
            });

            //  Chatbot de la app (máx. 6 mensajes por minuto; el límite diario vive en el controlador)
            Route::post('/chatbot/ask', [\App\Http\Controllers\Api\Academy\AcademyChatbotController::class, 'ask'])
                ->middleware('throttle:6,1');
            //  Permiso del aviso de IA (se pide una vez) y reporte de respuestas
            Route::get('/chatbot/consent', [\App\Http\Controllers\Api\Academy\AcademyChatbotController::class, 'consent']);
            Route::post('/chatbot/consent', [\App\Http\Controllers\Api\Academy\AcademyChatbotController::class, 'acceptConsent'])
                ->middleware('throttle:10,1');
            Route::post('/chatbot/report', [\App\Http\Controllers\Api\Academy\AcademyChatbotController::class, 'report'])
                ->middleware('throttle:10,1');

            // 🧾 Sincroniza compras de RevenueCat (después de pagar y en "Restaurar compras")
            Route::post('/purchases/sync', [\App\Http\Controllers\Api\Academy\PurchaseSyncController::class, 'sync'])
                ->middleware('throttle:10,1');

        });

        // ========================================================================
        // 🔄 RUTAS SECUNDARIAS (Endpoints directos por UID que no llevan el prefijo de la compañía)
        // ========================================================================

        // 🔔 Notificaciones (Globales del usuario)
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::get('/notifications/unread', [NotificationController::class, 'unread']);
        Route::get('/notifications/unread/count', [NotificationController::class, 'countUnread']);
        Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead']);
        Route::post('/notifications/read-all', [NotificationController::class, 'markAll']);
        Route::get('/notice-levels', [NoticeLevelController::class, 'index']);

    });

    // Rutas de Afiliados
    Route::prefix('partner')->group(function () {
        // Registro Público
        Route::post('/register', App\Http\Controllers\Api\Partner\AffiliateRegisterController::class);

        Route::post('/register/verify', App\Http\Controllers\Api\Partner\VerifyRegistrationController::class);

        // Rutas Protegidas
        Route::middleware('auth:sanctum')->group(function () {

            Route::get('/sales', [PartnerSaleController::class, 'index']);

            Route::get('/me', App\Http\Controllers\Api\Partner\AffiliateMeController::class);

            // ==========================================
            // 📁 MIS ARCHIVOS (Carpetas y Documentos Globales del Usuario)
            // ==========================================
            // Requerimos el UID de la compañía en la URL para saber a qué entorno asociar los registros,
            // pero NO validamos permisos de Spatie.
            Route::prefix('companies/{companyUid}')->group(function () {

                // 📂 Gestión de Carpetas

                Route::get('/folders', [\App\Http\Controllers\Api\Partner\PartnerFolderController::class, 'index']);
                Route::post('/folders', [\App\Http\Controllers\Api\Partner\PartnerFolderController::class, 'store']);
                Route::get('/folders/{folderUid}', [\App\Http\Controllers\Api\Partner\PartnerFolderController::class, 'show']);
                Route::put('/folders/{folderUid}', [\App\Http\Controllers\Api\Partner\PartnerFolderController::class, 'update']);
                Route::delete('/folders/{folderUid}', [\App\Http\Controllers\Api\Partner\PartnerFolderController::class, 'destroy']);

                // 📄 Gestión de Documentos
                Route::post('/documents/presign', [\App\Http\Controllers\Api\Partner\PartnerDocumentController::class, 'presign']);
                Route::post('/documents/confirm', [\App\Http\Controllers\Api\Partner\PartnerDocumentController::class, 'confirm']);
                Route::delete('/documents/{documentUid}', [\App\Http\Controllers\Api\Partner\PartnerDocumentController::class, 'destroy']);

                Route::post('/documents/{documentUid}/send-email', [\App\Http\Controllers\Api\Partner\PartnerDocumentController::class, 'sendViaEmail'])
                    ->middleware('throttle:5,1');

                // 👁️ Visualizar/Descargar (Firma URL de lectura temporal de R2)
                Route::get('/documents/{documentUid}/view', [\App\Http\Controllers\Api\Partner\PartnerDocumentController::class, 'view']);
                Route::get('/documents/{documentUid}/download', [\App\Http\Controllers\Api\Partner\PartnerDocumentController::class, 'download']);

                // ==========================================
                // 📅 CALENDARIO (Portal del Partner - Solo Lectura)
                // ==========================================
                Route::prefix('events')->group(function () {
                    // 📋 Listar eventos en un rango de fechas
                    Route::get('/', [\App\Http\Controllers\Api\Partner\Calendar\CalendarController::class, 'index']);

                    // 👁️ Ver detalle de un evento específico
                    Route::get('/{eventUid}', [\App\Http\Controllers\Api\Partner\Calendar\CalendarController::class, 'show']);
                });

                // ==========================================
                // 🏦 DATOS BANCARIOS (Portal del Partner)
                // ==========================================
                Route::prefix('bank-accounts')->group(function () {
                    Route::get('/', [\App\Http\Controllers\Api\Partner\PartnerBankAccountController::class, 'index']);
                    Route::post('/', [\App\Http\Controllers\Api\Partner\PartnerBankAccountController::class, 'store']);
                    Route::get('/{accountUid}', [\App\Http\Controllers\Api\Partner\PartnerBankAccountController::class, 'show']);
                    Route::put('/{accountUid}', [\App\Http\Controllers\Api\Partner\PartnerBankAccountController::class, 'update']);
                    Route::delete('/{accountUid}', [\App\Http\Controllers\Api\Partner\PartnerBankAccountController::class, 'destroy']);
                });

                // ==========================================
                // 🛡️ YEL INSURANCE (Portal del Cliente/Partner)
                // ==========================================
                Route::prefix('insurance-applications')->group(function () {
                    // 📋 Listar solicitudes (GET: /api/v1/partner/companies/{companyUid}/insurance-applications)
                    Route::get('/', [\App\Http\Controllers\Api\Partner\Insurance\InsuranceApplicationController::class, 'index']);

                    // ➕ Crear nueva solicitud (POST: /api/v1/partner/companies/{companyUid}/insurance-applications)
                    Route::post('/', [\App\Http\Controllers\Api\Partner\Insurance\InsuranceApplicationController::class, 'store']);

                    // 👁️ Ver detalle específico (GET: /api/v1/partner/companies/{companyUid}/insurance-applications/{applicationUid})
                    Route::get('/{applicationUid}', [\App\Http\Controllers\Api\Partner\Insurance\InsuranceApplicationController::class, 'show']);
                });

                // ==========================================
                // 🏢 MÓDULO INVESTOR READY (Portal del Partner) cambios
                // ==========================================
                Route::prefix('investor-ready')->group(function () {

                    // Propiedades del Partner
                    Route::get('/properties', [\App\Http\Controllers\Api\Partner\InvestorReady\PropertyController::class, 'index']);
                    Route::post('/properties', [\App\Http\Controllers\Api\Partner\InvestorReady\PropertyController::class, 'store']);
                    Route::get('/properties/{propertyUid}', [\App\Http\Controllers\Api\Partner\InvestorReady\PropertyController::class, 'show']);
                    Route::put('/properties/{propertyUid}', [\App\Http\Controllers\Api\Partner\InvestorReady\PropertyController::class, 'update']);
                    Route::delete('/properties/{propertyUid}', [\App\Http\Controllers\Api\Partner\InvestorReady\PropertyController::class, 'destroy']);
                    // Niveles y Beneficios
                    Route::get('/my-tier', [\App\Http\Controllers\Api\Partner\InvestorReady\InvestorTierController::class, 'current']);
                    Route::get('/tiers', [\App\Http\Controllers\Api\Partner\InvestorReady\InvestorTierController::class, 'index']);

                    Route::get('/external-properties', [ExternalPropertyController::class, 'index']);

                });

                // 👇 Ruta para el catálogo de servicios del Partner
                Route::get('/partner-services', [\App\Http\Controllers\Api\Partner\PartnerServiceController::class, 'index']);

                Route::post('/partner-services/{serviceUid}/checkout', [\App\Http\Controllers\Api\Partner\PartnerServiceController::class, 'checkout']);

                Route::post('/partner-services/{serviceUid}/send-email', [\App\Http\Controllers\Api\Partner\PartnerServiceController::class, 'sendViaEmail'])
                    ->middleware('throttle:5,1');

                Route::prefix('loan-applications')->group(function () {
                    // 📋 Listar solicitudes
                    Route::get('/', [\App\Http\Controllers\Api\Partner\Loan\LoanApplicationController::class, 'index']);

                    // ➕ Crear nueva solicitud
                    Route::post('/', [\App\Http\Controllers\Api\Partner\Loan\LoanApplicationController::class, 'store']);

                    // 👁️ Ver detalle específico
                    Route::get('/{applicationUid}', [\App\Http\Controllers\Api\Partner\Loan\LoanApplicationController::class, 'show']);
                });

                // Dashboard Stats & Gráficas de uso exclusivo del Yel Pro
                Route::get('/dashboard/stats', [PartnerDashboardController::class, 'index']);
            });

        });
    });

    // rutas para yelpro

    Route::middleware('auth:sanctum')->group(function () {

        Route::prefix('yelpro')->group(function () {

            Route::post('/chatbot/ask', [ChatbotController::class, 'ask']);

            // Todas las rutas de YelPro requerirán el UID de la compañía
            Route::prefix('companies/{companyUid}')->group(function () {

                // 📂 Listar carpetas compartidas con YelPro
                // GET: /api/v1/yelpro/companies/{companyUid}/shared-folders
                Route::get('/shared-folders', [YelproFolderController::class, 'index']);

                Route::get('/events', [OrgEventYelProController::class, 'index']);
                Route::get('/events/{eventUid}', [OrgEventYelProController::class, 'show']);

                Route::post('/events/{eventUid}/attendance', [OrgEventYelProController::class, 'toggleAttendance']);

                // 👇 AQUÍ AGREGAS LAS RUTAS DE FEEDBACK 👇
                Route::post('/feedbacks', [\App\Http\Controllers\Api\Yelpro\YelproFeedbackController::class, 'store']);
                // (Opcional) Si quieres que el usuario vea sus reportes anteriores:
                Route::get('/feedbacks', [\App\Http\Controllers\Api\Yelpro\YelproFeedbackController::class, 'index']);

            });

        });

    });

    // ========================================================================
    // RUTAS PARA YEL INVESTOR PUBLICAS DONDE NO SE OCUPA TOKEN sanctum
    // ========================================================================

    Route::prefix('investor')->group(function () {
        Route::post('/register', InvestorRegisterController::class);

    });

    // ========================================================================
    // RUTAS PARA YEL INVESTOR (B2C / Compras directas)
    // ========================================================================

    Route::middleware('auth:sanctum')->group(function () {

        Route::prefix('investor')->group(function () {

            // Todas las rutas de Investor que requieran la compañía
            Route::prefix('companies/{companyUid}')->group(function () {

                //  Ruta para el catálogo de servicios de Yel Investor
                Route::get('/services', [InvestorServiceController::class, 'index']);

                Route::post('/checkout/create-session', [InvestorCheckoutController::class, 'createSession']);

                Route::post('/referrals', [InvestorReferralController::class, 'store']);
                Route::get('/dashboard', [InvestorDashboardController::class, 'index']);

                Route::get('/my-orders', [InvestorOrderController::class, 'index']);
            });

        });
    });

    // 👥 Comunidad: grupos visibles sin cuenta (Academy web)
    Route::get('/public/org-companies/{companyUid}/community/groups', \App\Http\Controllers\Api\Community\PublicGroupController::class)
        ->middleware('throttle:60,1,community-public');

    // ========================================================================
    // 🎫 TICKETING Y EVENTOS (YEL Tickets Web)
    // ========================================================================
    Route::prefix('public/org-companies/{companyUid}/events')->group(function () {

        // Catálogo de eventos
        Route::get('/', [EventCatalogController::class, 'index']);
        Route::get('/{slug}', [EventCatalogController::class, 'show']);
        Route::post('/{slug}/register', [EventRegistrationController::class, 'store']);
        Route::post('/{slug}/verify', [EventRegistrationController::class, 'verify']);
    });

});
