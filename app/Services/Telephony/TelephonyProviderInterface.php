<?php

namespace App\Services\Telephony;

use App\Models\LiveCall;
use App\Models\Transfer;
use App\Models\User;

/**
 * Voice operations the transfer engine needs. Every leg of a live call
 * (vendor, prospect, agent) is a participant in ONE conference, so the
 * prospect never drops while agents join, leave or queue. Methods throw
 * a RuntimeException with a readable reason when the provider refuses.
 *
 * The provider only moves audio. Every business decision (who may take
 * which call, queue order, reservations) lives in TransferService.
 */
interface TelephonyProviderInterface
{
    /** True when real calls are placed (false = demo mode). */
    public function isLive(): bool;

    /** Ring the vendor into the call's conference (browser softphone or their phone). */
    public function connectVendor(LiveCall $call, User $vendorUser): void;

    /** Dial the prospect from the shared DID into the call's conference. */
    public function dialProspect(LiveCall $call): void;

    /** Ring the transfer's agent into the call's conference. */
    public function connectAgent(Transfer $transfer): void;

    /** Put the prospect on announced hold (true) or take them off it (false). */
    public function setProspectHold(LiveCall $call, bool $hold): void;

    /** Drop the vendor's leg; the prospect (and agent) stay connected. */
    public function removeVendor(LiveCall $call): void;

    /** Stop the agent leg (ringing or connected). */
    public function hangUpAgent(Transfer $transfer): void;

    /** End the whole call; optionally play a message to the prospect first. */
    public function endLiveCall(LiveCall $call, ?string $prospectMessage = null): void;

    /** Whether a vendor's external dialer can hand calls in (via the shared DID + code). */
    public function supportsDialerBridge(): bool;
}
