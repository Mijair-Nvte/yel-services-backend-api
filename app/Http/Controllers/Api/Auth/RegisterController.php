<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Mail\VerifyRegistrationOtpMail;
use App\Models\OrgCompany;
use App\Models\OrgCustomer;
use App\Models\User;
use App\Services\Auth\ConsentRecorder;
use App\Support\SafeMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RegisterController extends Controller
{
    public function __invoke(Request $request, ConsentRecorder $consents)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'source' => ['required', 'in:dashboard,yel_mobile,yel_pro,yel_investor,yel_courses,marketplace'],
            'company_uid' => ['nullable', 'string', 'required_if:source,yel_mobile,yel_courses,marketplace'],

            // Consentimientos (config/consents.php). YEL Academy los envía siempre; son opcionales
            // para no romper el registro de apps y webs que todavía no los mandan (ej. Créalo).
            'consent_version' => ['nullable', 'string', Rule::in(ConsentRecorder::versions())],
            'accept_terms' => ['exclude_without:consent_version', 'accepted'],
            'sms_consent' => ['nullable', 'boolean'],
            // Opcional: el permiso de SMS se da sin número; el teléfono se toma después
            // (por ejemplo, al registrarse a un evento).
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9\s\-().]{7,20}$/'],
        ], [
            'accept_terms.accepted' => 'Debes ser mayor de 18 años y aceptar los Términos y la Política de privacidad.',
            'phone.regex' => 'Ingresa un número de teléfono válido.',
        ]);

        DB::beginTransaction();

        try {
            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
            ]);

            // La contraseña la eligió el propio usuario (no es una cuenta importada)
            $user->forceFill(['password_set_at' => now()])->save();

            $nameParts = explode(' ', $request->name);
            $firstName = $nameParts[0];
            $lastName = count($nameParts) > 1 ? implode(' ', array_slice($nameParts, 1)) : null;

            $phone = $request->filled('consent_version') ? $request->input('phone') : null;

            $profile = ['first_name' => $firstName, 'last_name' => $lastName];
            if ($phone) {
                $profile['phone'] = $phone;
            }
            $user->profile()->update($profile);

            $companyId = null;

            switch ($request->source) {
                case 'yel_mobile':
                case 'yel_courses':
                case 'marketplace':
                    // Alumnos / clientes: solo ficha en el CRM.
                    // Sin org_company_users ni roles: su acceso lo definen sus inscripciones.
                    $companyId = $this->linkCustomerToCompany($user, $firstName, $lastName, $request->company_uid, $phone);
                    break;
                case 'dashboard':
                case 'yel_pro':
                case 'yel_investor':
                    break;
            }

            // Términos, SMS y aviso de correo, con el texto exacto que vio la persona
            if ($request->filled('consent_version')) {
                $consents->recordRegistration($user, $request, $companyId);
            }

            // Generamos el OTP de 6 dígitos
            $otp = sprintf('%06d', random_int(1, 999999));
            Cache::put('register_otp_'.$user->id, $otp, now()->addMinutes(15));

            DB::commit();

            // Después de guardar: si el correo falla, la cuenta queda creada y puede pedir otro código
            SafeMail::send($user->email, new VerifyRegistrationOtpMail($otp, $user->name), ['user_id' => $user->id]);

            return response()->json([
                'message' => 'Cuenta creada. Por favor verifica tu correo.',
                'requiresOtp' => true,
                'user_id' => $user->id,
                'email' => $user->email,
            ], 201);

        } catch (ValidationException $e) {
            DB::rollBack();

            return response()->json(['errors' => $e->errors()], 422);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json(['message' => 'Ocurrió un error al registrar: '.$e->getMessage()], 500);
        }
    }

    /**
     * Vincula (o crea) la ficha del cliente en el CRM de la empresa.
     * Los alumnos de la app y la web de cursos NO se agregan a org_company_users
     * ni reciben roles de Spatie.
     */
    private function linkCustomerToCompany(User $user, string $firstName, ?string $lastName, string $companyUid, ?string $phone = null): int
    {
        $company = OrgCompany::where('uid', $companyUid)->firstOrFail();

        $customer = OrgCustomer::withTrashed()
            ->where('org_company_id', $company->id)
            ->where('email', $user->email)
            ->first();

        if ($customer) {
            if ($customer->trashed()) {
                $customer->restore();
            }

            $customer->update([
                'user_id' => $customer->user_id ?? $user->id,
                'first_name' => $customer->first_name ?: $firstName,
                'last_name' => $customer->last_name ?: $lastName,
                'phone' => $customer->phone ?: $phone,
            ]);

            return $company->id;
        }

        // El modelo OrgCustomer genera el uid automáticamente
        OrgCustomer::create([
            'org_company_id' => $company->id,
            'user_id' => $user->id,
            'email' => $user->email,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'phone' => $phone,
        ]);

        return $company->id;
    }
}
