<?php

namespace App\Services\Telephony;

use App\Models\LiveCall;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Demo mode: no real call is placed. Each leg gets a fake id so the
 * whole desk / workstation / live board flow can be clicked through
 * before a Twilio account exists. The spec is explicit that this is NOT
 * the M0 proof — only real Twilio calls count (§12 milestone rule).
 */
class NullTelephonyProvider implements TelephonyProviderInterface
{
    public function isLive(): bool
    {
        return false;
    }

    public function connectVendor(LiveCall $call, User $vendorUser): void
    {
        $call->update(['vendor_call_sid' => self::fakeSid()]);
    }

    public function dialProspect(LiveCall $call): void
    {
        $call->update(['prospect_call_sid' => self::fakeSid(), 'conference_sid' => $call->conference_sid ?? 'DEMO-CF-'.$call->id]);
    }

    public function connectAgent(Transfer $transfer): void
    {
        $sid = self::fakeSid();

        $transfer->update(['agent_call_sid' => $sid, 'external_call_id' => $sid]);
    }

    public function setProspectHold(LiveCall $call, bool $hold): void {}

    public function removeVendor(LiveCall $call): void {}

    public function hangUpAgent(Transfer $transfer): void {}

    public function endLiveCall(LiveCall $call, ?string $prospectMessage = null): void {}

    public function supportsDialerBridge(): bool
    {
        return false;
    }

    protected static function fakeSid(): string
    {
        return 'DEMO'.Str::upper(Str::random(30));
    }
}
