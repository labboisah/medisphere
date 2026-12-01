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
            'installation_uuid' => ['required', 'uuid'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $email = Str::lower(trim($data['email']));
        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        if (! $user || ! Hash::check($data['password'], $user->getAuthPassword())) {
            return response()->json(['message' => 'Activation code or account credentials are invalid or unauthorized.'], 422);
        }

        $installationUuid = Str::lower($data['installation_uuid']);
        $activationCode = trim($data['activation_code']);
        $activation = DB::transaction(function () use ($user, $installationUuid, $activationCode): ?array {
            $installation = ServerInstallation::query()
                ->where('installation_uuid', $installationUuid)
                ->lockForUpdate()
                ->first();

            if (! $installation
                || $installation->status !== 'activation_code_issued'
                || ! $installation->activation_code_expires_at
                || $installation->activation_code_expires_at->isPast()
                || ! is_string($installation->activation_code_hash)
                || ! hash_equals($installation->activation_code_hash, ServerActivationCode::hash($activationCode))) {
                return null;
            }

            $organization = $installation->organization;
            $link = $organization->kernelBridgeAccountLink;
            if (! OrganizationAccess::can($user, $organization, 'servers.manage')
                || ! $link
                || $link->status !== 'approved'
                || ! is_string($installation->encrypted_kernelbridge_activation_code)
                || $installation->encrypted_kernelbridge_activation_code === '') {
                return null;
            }

            return [
                'installation_uuid' => $installation->installation_uuid,
                'activation_code' => $installation->encrypted_kernelbridge_activation_code,
                'expires_at' => $installation->activation_code_expires_at->toISOString(),
            ];
        });

        if (! $activation) {
            return response()->json(['message' => 'Activation code or account credentials are invalid or unauthorized.'], 422);
        }

        return response()->json(['data' => $activation])
            ->header('Cache-Control', 'no-store, private');
    }
}
