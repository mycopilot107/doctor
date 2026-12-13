<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\ChangePasswordRequest;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Http\Requests\Api\V1\Auth\SelectClinicRequest;
use App\Http\Requests\Api\V1\Auth\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\Otp;
use App\Models\User;
use App\Services\Auth\AuthService;
use App\Support\TenantContext;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    private const OTP_TTL_MINUTES = 10;

    public function __construct(private readonly AuthService $auth) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $user = $this->auth->attemptLogin(
            $request->validated('login'),
            $request->validated('password'),
            $request->ip(),
        );

        $token = $this->auth->createToken(
            $user,
            $request->validated('device_name') ?? 'api',
        );

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => new UserResource($user->loadMissing('clinic')),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json(['message' => 'Logged out.']);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->loadMissing('clinic'));
    }

    public function updateProfile(UpdateProfileRequest $request): UserResource
    {
        $user = $request->user();

        $user->fill($request->validated());

        // A new mobile number must be verified again before it is trusted.
        if ($user->isDirty('mobile')) {
            $user->mobile_verified_at = null;
        }

        $user->save();

        return new UserResource($user->load('clinic'));
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        $user->forceFill(['password' => $request->validated('password')])->save();

        if ($request->boolean('revoke_other_tokens')) {
            $current = $user->currentAccessToken();

            $user->tokens()
                ->when($current instanceof PersonalAccessToken, fn ($query) => $query->where('id', '!=', $current->id))
                ->delete();
        }

        return response()->json(['message' => 'Password changed.']);
    }

    /**
     * Clinics the user belongs to (for the clinic picker).
     */
    public function clinics(Request $request): JsonResponse
    {
        return response()->json(['data' => UserResource::membershipsFor($request->user())]);
    }

    /**
     * Switch the active clinic to one the user is a member of. Super admins
     * are not tied to a clinic (they use the X-Clinic-Id header), so this is
     * a no-op for them.
     */
    public function selectClinic(SelectClinicRequest $request, TenantContext $tenant): UserResource|JsonResponse
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            return response()->json([
                'message' => 'Super admins select a clinic with the X-Clinic-Id header.',
            ], 422);
        }

        $membership = $user->memberships()
            ->where('is_active', true)
            ->where('clinic_id', $request->validated('clinic_id'))
            ->with(['clinic', 'role'])
            ->first();

        if ($membership === null || $membership->clinic === null) {
            return response()->json(['message' => 'You are not a member of that clinic.'], 403);
        }

        // Permissions come from users.role, so switching must not carry a
        // role into a clinic where the membership grants a different one.
        if ($membership->role !== null && $membership->role->slug !== $user->role->value) {
            return response()->json(['message' => 'Your role in that clinic differs; please sign in to it separately.'], 403);
        }

        if (! $membership->clinic->status->canAccess()) {
            return response()->json(['message' => 'That clinic account is suspended.'], 403);
        }

        $user->forceFill(['clinic_id' => $membership->clinic_id])->save();
        $tenant->set((int) $membership->clinic_id, $user);

        return new UserResource($user->load('clinic'));
    }

    public function forgot(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        Password::sendResetLink($request->only('email'));

        // Always respond the same way to avoid account enumeration.
        return response()->json([
            'message' => 'If that email address is registered, a reset link has been sent.',
        ]);
    }

    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::reset(
            $data,
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                $user->tokens()->delete();

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json(['message' => __($status)], 422);
        }

        return response()->json(['message' => __($status)]);
    }

    /**
     * Stub: generates and stores an OTP. SMS delivery is not wired up yet.
     */
    public function sendOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'purpose' => ['nullable', 'string', 'in:login,verify_mobile,reset_password'],
        ]);

        $purpose = $data['purpose'] ?? 'verify_mobile';
        $identifier = $this->auth->normalizeMobile($data['identifier']);

        Otp::where('identifier', $identifier)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->delete();

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        Otp::create([
            'identifier' => $identifier,
            'code_hash' => Hash::make($code),
            'purpose' => $purpose,
            'expires_at' => now()->addMinutes(self::OTP_TTL_MINUTES),
        ]);

        // TODO: dispatch through an SMS gateway.
        Log::info('OTP generated', ['identifier' => $identifier, 'purpose' => $purpose]);

        $response = [
            'message' => 'OTP sent.',
            'expires_in' => self::OTP_TTL_MINUTES * 60,
        ];

        if (app()->environment('local', 'testing')) {
            $response['debug_code'] = $code;
        }

        return response()->json($response);
    }

    /**
     * Stub: verifies an OTP and marks the matching user's mobile as verified.
     */
    public function verifyOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'size:6'],
            'purpose' => ['nullable', 'string', 'in:login,verify_mobile,reset_password'],
        ]);

        $purpose = $data['purpose'] ?? 'verify_mobile';
        $identifier = $this->auth->normalizeMobile($data['identifier']);

        $otp = Otp::usable()
            ->where('identifier', $identifier)
            ->where('purpose', $purpose)
            ->latest('id')
            ->first();

        if ($otp === null) {
            return response()->json(['message' => 'Invalid or expired OTP.'], 422);
        }

        if (! Hash::check($data['code'], $otp->code_hash)) {
            $otp->increment('attempts');

            // Burn the code once the attempt budget is spent so it cannot be brute forced.
            if ($otp->attempts >= (int) config('security.otp_max_attempts')) {
                $otp->update(['consumed_at' => now()]);

                return response()->json([
                    'message' => 'Too many incorrect attempts. Please request a new OTP.',
                ], 429);
            }

            return response()->json(['message' => 'Invalid or expired OTP.'], 422);
        }

        $otp->update(['consumed_at' => now()]);

        if ($purpose === 'verify_mobile') {
            User::where('mobile', $identifier)
                ->whereNull('mobile_verified_at')
                ->update(['mobile_verified_at' => now()]);
        }

        return response()->json(['message' => 'OTP verified.', 'verified' => true]);
    }
}
