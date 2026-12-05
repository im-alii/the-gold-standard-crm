<?php

namespace App\Services\Telephony;

use App\Models\OneTimeSecretRecord;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Mandatory per-transfer handoff (spec §3.3): the vendor intake travels
 * to the receiving agent inside a fresh, single-use OneTimeSecret.
 *
 *  - One new secret per transfer, direct AND queued.
 *  - The share identifier is stored encrypted; the URL is never shown,
 *    flashed, logged or put in chat.
 *  - Only the transfer's own agent can redeem it, once, through the CRM.
 *    The revealed intake is cached encrypted for that agent so their
 *    screen-pop survives a page refresh without a second redemption.
 *  - Expired or failed: a new secret is created for the SAME transfer,
 *    once; if that fails too the screen-pop is blocked with an error and
 *    never falls back to another client's data.
 */
class OneTimeSecretService
{
    public static function isConfigured(): bool
    {
        $resolved = OneTimeSecretConfig::resolve();

        return ! empty($resolved['username']) && ! empty($resolved['api_token']);
    }

    /**
     * Create the transfer's secret. Returns null when OneTimeSecret is not
     * configured (demo). Throws when the API refuses, so the caller can
     * release the reservation instead of transferring without the secret.
     *
     * @return array{receipt_identifier: string}|null
     */
    public function createForTransfer(Transfer $transfer): ?array
    {
        if (! self::isConfigured()) {
            return null;
        }

        $resolved = OneTimeSecretConfig::resolve();
        $ttl = TelephonySettings::secretLifetimeSeconds((int) $resolved['ttl_seconds']);

        try {
            $response = Http::withBasicAuth($resolved['username'], $resolved['api_token'])
                ->timeout(10)
                ->post(OneTimeSecretConfig::baseUrl($resolved['region']).'/secret/conceal', [
                    'secret' => [
                        'secret' => (string) json_encode($this->payload($transfer)),
                        'ttl' => $ttl,
                    ],
                ]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('OneTimeSecret could not be reached, so the transfer was not created.', 0, $exception);
        }

        if (! $response->successful()) {
            throw new RuntimeException('OneTimeSecret could not create the transfer secret (HTTP '.$response->status().').');
        }

        $secretIdentifier = (string) $response->json('record.secret.identifier');
        $receiptIdentifier = (string) $response->json('record.receipt.identifier');

        if ($secretIdentifier === '' || $receiptIdentifier === '') {
            throw new RuntimeException('OneTimeSecret returned an unexpected response while creating the transfer secret.');
        }

        $existing = $transfer->oneTimeSecretRecord()->first();

        OneTimeSecretRecord::updateOrCreate(
            ['transfer_id' => $transfer->id],
            [
                'provider_ref' => $receiptIdentifier,
                'secret_identifier' => $secretIdentifier,
                'expires_at' => now()->addSeconds($ttl),
                'redeemed_at' => null,
                'redeemed_by' => null,
                'attempts' => ($existing?->attempts ?? 0) + 1,
            ]
        );

        return ['receipt_identifier' => $receiptIdentifier];
    }

    /**
     * The intake for the agent's screen-pop. Only the transfer's agent may
     * call this. Returns the payload plus where it came from: 'secret'
     * (redeemed OneTimeSecret) or 'crm' (demo, OneTimeSecret not set up).
     *
     * @return array{source: string, intake: array<string, mixed>}
     */
    public function intakeForAgent(Transfer $transfer, User $agentUser): array
    {
        $transfer->loadMissing('agent');

        if ($transfer->agent?->user_id !== $agentUser->id) {
            throw new RuntimeException('This handoff belongs to another agent.');
        }

        if (! self::isConfigured()) {
            return ['source' => 'crm', 'intake' => $this->payload($transfer)];
        }

        $cacheKey = 'ots-intake:'.$transfer->id.':'.$agentUser->id;
        $cached = Cache::get($cacheKey);

        if (is_string($cached)) {
            return ['source' => 'secret', 'intake' => (array) json_decode(Crypt::decryptString($cached), true)];
        }

        $intake = $this->redeem($transfer, $agentUser) ?? $this->recreateAndRedeem($transfer, $agentUser);

        if ($intake === null) {
            throw new RuntimeException('The secure handoff for this call expired and could not be recreated. Ask the vendor for the client details — no other client data is shown.');
        }

        Cache::put($cacheKey, Crypt::encryptString((string) json_encode($intake)), now()->addHours(4));

        return ['source' => 'secret', 'intake' => $intake];
    }

    /**
     * Reveal the stored secret once. Null when it is missing, already
     * redeemed or expired.
     *
     * @return array<string, mixed>|null
     */
    protected function redeem(Transfer $transfer, User $agentUser): ?array
    {
        $record = $transfer->oneTimeSecretRecord()->first();

        if ($record === null || $record->isRedeemed() || empty($record->secret_identifier)) {
            return null;
        }

        $resolved = OneTimeSecretConfig::resolve();

        try {
            $response = Http::withBasicAuth($resolved['username'], $resolved['api_token'])
                ->timeout(10)
                ->post(OneTimeSecretConfig::baseUrl($resolved['region']).'/secret/'.$record->secret_identifier.'/reveal', [
                    'continue' => true,
                ]);
        } catch (ConnectionException) {
            return null;
        }

        $value = $response->successful() ? $response->json('record.secret_value') : null;

        if (! is_string($value) || $value === '') {
            return null;
        }

        $intake = json_decode($value, true);

        if (! is_array($intake) || (int) ($intake['transfer_id'] ?? 0) !== $transfer->id) {
            // Never show a payload that is not this transfer's.
            return null;
        }

        $record->update([
            'redeemed_at' => now(),
            'redeemed_by' => $agentUser->id,
            'secret_identifier' => null,
        ]);

        return $intake;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function recreateAndRedeem(Transfer $transfer, User $agentUser): ?array
    {
        $record = $transfer->oneTimeSecretRecord()->first();

        if ($record !== null && $record->attempts >= 3) {
            return null;
        }

        try {
            $this->createForTransfer($transfer);
        } catch (RuntimeException) {
            return null;
        }

        return $this->redeem($transfer, $agentUser);
    }

    /**
     * The per-transfer intake (spec §3.3): no SSN, no bank details.
     *
     * @return array<string, mixed>
     */
    public function payload(Transfer $transfer): array
    {
        $transfer->loadMissing(['lead', 'vendor', 'liveCall.vendorUser']);
        $lead = $transfer->lead;

        return [
            'transfer_id' => $transfer->id,
            'client_name' => $lead?->client_name,
            'phone' => $lead?->callback_number,
            'state' => $lead?->state,
            'coverage_amount' => $lead?->coverage_amount,
            'vendor' => $transfer->vendor?->name,
            'vendor_user' => $transfer->liveCall?->vendorUser?->name,
            'lead_source' => $lead?->lead_source,
            'campaign' => $lead?->campaign,
            'vendor_reference' => $lead?->vendor_reference,
            'notes' => $lead?->notes,
        ];
    }
}
