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

            if (! $installation
                || $installation->status !== 'activation_code_issued'
                || ! $installation->activation_code_expires_at
                || $installation->activation_code_expires_at->isPast()
                || ! is_string($installation->activation_code_hash)
                || ! hash_equals($installation->activation_code_hash, ServerActivationCode::hash($activationCode))) {
                return ['error_code' => 'activation_code_invalid'];
            }

            $organization = $installation->organization;
            $link = $organization->kernelBridgeAccountLink;
            if (! OrganizationAccess::can($user, $organization, 'servers.manage')) {
                return ['error_code' => 'server_management_forbidden'];
            }
            if (! $link || $link->status !== 'approved') {
                return ['error_code' => 'license_inactive'];
            }
            if (! is_string($installation->encrypted_kernelbridge_activation_code)
                || $installation->encrypted_kernelbridge_activation_code === '') {
                return ['error_code' => 'activation_code_invalid'];
            }

            return [
                'installation_uuid' => $installation->installation_uuid,
                'activation_code' => $installation->encrypted_kernelbridge_activation_code,
                'expires_at' => $installation->activation_code_expires_at->toISOString(),
            ];
        });

        if (isset($activation['error_code'])) {
            [$status, $message] = match ($activation['error_code']) {
                'activation_code_invalid' => [422, 'The Platform activation code is invalid, expired, or replaced.'],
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
