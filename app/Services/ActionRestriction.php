<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;

class ActionRestriction
{
    public function ensureAllowed(User $user, string $action): void
    {
        if (!$user->action_blocked_at) return;

        $actionLabel = match ($action) {
            'apply' => 'applying for jobs',
            'post' => 'posting or editing jobs',
            'hire' => 'hiring applicants',
            default => 'this action',
        };
        $message = "This account is restricted from {$actionLabel}.";
        if ($user->action_block_reason) $message .= ' Due to: '.$user->action_block_reason;

        throw new HttpResponseException(response()->json([
            'status' => 'error',
            'message' => $message,
            'action_restricted' => true,
        ], 403));
    }
}
