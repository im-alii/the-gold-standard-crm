<?php

namespace App\Http\Controllers;

use App\Services\Telephony\TwilioAccessToken;
use App\Services\Telephony\TwilioConfig;
use App\Services\Telephony\TwilioTelephonyProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Short-lived Twilio Access Token for the logged-in user's browser
 * softphone. Incoming calls only; vendors and closers only.
 */
class TelephonyTokenController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $user = Auth::user();

        if (! $user->can('transfers.create') && ! $user->can('transfers.view.own')) {
            abort(403);
        }

        if (! TwilioConfig::isLive()) {
            return response()->json(['demo' => true, 'message' => 'Demo mode — no softphone needed.']);
        }

        try {
            $token = TwilioAccessToken::forIdentity(TwilioTelephonyProvider::identityFor($user));
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }

        return response()->json([
            'token' => $token,
            'identity' => TwilioTelephonyProvider::identityFor($user),
            'ttl' => TwilioAccessToken::DEFAULT_TTL_SECONDS,
        ]);
    }
}
