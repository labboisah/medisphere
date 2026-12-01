<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ServerInstallation;
use App\Models\User;
use App\Support\ServerActivationCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ServerActivationExchangeController
{
    public function exchange(Request $request): JsonResponse
    {
        $data = $request->validate([
            'activation_code' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $email = Str::lower(trim($data['email']));
        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        if (! $user || ! Hash::check($data['password'], $user->getAuthPassword())) {
            return response()->json([
                'message' => 'Platform account credentials were rejected.',
                'code' => 'invalid_credentials',
            ], 401)->header('Cache-Control', 'no-store, private');
        }

        $activationCode = trim($data['activation_code']);
        $activation = DB::transaction(function () use ($user, $activationCode): array {
            $installation = ServerInstallation::query()
                ->where('activation_code_hash', ServerActivationCode::hash($activationCode))
                ->lockForUpdate()
                ->first();

            if (! $installation) {
                return ['error_code' => 'activation_code_not_found'];
            }

            $organization = $installation->organization;
            if (! OrganizationAccess::can($user, $organization, 'servers.manage')) {
                return ['error_code' => 'server_management_forbidden'];
            }

            if ($installation->status !== 'activation_code_issued') {
                return ['error_code' => 'activation_code_not_issued'];
            }
            if (! $installation->activation_code_expires_at) {
                return ['error_code' => 'activation_code_expiry_missing'];
            }
            if ($installation->activation_code_expires_at->isPast()) {
                return ['error_code' => 'activation_code_expired'];
            }
            if (! is_string($installation->activation_code_hash)
                || ! hash_equals($installation->activation_code_hash, ServerActivationCode::hash($activationCode))) {
                return ['error_code' => 'activation_code_hash_mismatch'];
            }

            $link = $organization->kernelBridgeAccountLink;
            if (! $link || $link->status !== 'approved') {
                return ['error_code' => 'license_inactive'];
            }
            if (! is_string($installation->encrypted_kernelbridge_activation_code)
                || $installation->encrypted_kernelbridge_activation_code === '') {
                return ['error_code' => 'kernelbridge_activation_code_missing'];
            }

            return [
                'installation_uuid' => $installation->installation_uuid,
                'activation_code' => $installation->encrypted_kernelbridge_activation_code,
                'expires_at' => $installation->activation_code_expires_at->toISOString(),
            ];
        });

        if (isset($activation['error_code'])) {
            [$status, $message] = match ($activation['error_code']) {
                'activation_code_not_found' => [422, 'MediSphere Platform could not find this code. Confirm you entered the latest code issued for this registered server in the same Platform environment.'],
                'activation_code_not_issued' => [422, 'This registered installation no longer has an issued activation code. Issue a new code from its Platform installation record.'],
                'activation_code_expiry_missing' => [422, 'This Platform activation code has no expiry recorded. Issue a fresh code for this registered installation.'],
                'activation_code_expired' => [422, 'This Platform activation code has expired. Issue a fresh code for this registered installation.'],
                'activation_code_hash_mismatch' => [422, 'The Platform activation code record could not be verified. Issue a fresh code; if this persists, check that Platform instances share the same APP_KEY and database.'],
                'kernelbridge_activation_code_missing' => [409, 'Platform found the code, but its linked KernelBridge activation code is missing. Recover or issue a code from the registered installation.'],
                'server_management_forbidden' => [403, 'This Platform account cannot manage the registered server.'],
                'license_inactive' => [409, 'The linked KernelBridge account is not active.'],
            };

            return response()->json([
                'message' => $message,
                'code' => $activation['error_code'],
            ], $status)->header('Cache-Control', 'no-store, private');
        }

        return response()->json(['data' => $activation])
            ->header('Cache-Control', 'no-store, private');
    }
}
