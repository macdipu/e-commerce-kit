<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;

/**
 * Staff "Forgot password" when no link could be sent (unknown e-mail, or one was sent a moment ago):
 * the same answer as when a link was sent, so the form cannot be used to find staff addresses.
 */
class ResetLinkRequested implements FailedPasswordResetLinkRequestResponse
{
    public function __construct(protected string $status = '') {}

    public function toResponse($request)
    {
        return $request->wantsJson()
            ? new JsonResponse(['message' => __(Password::RESET_LINK_SENT)], 200)
            : back()->with('status', __(Password::RESET_LINK_SENT));
    }
}
