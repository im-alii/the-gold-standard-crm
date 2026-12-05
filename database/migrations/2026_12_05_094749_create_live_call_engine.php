<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Live-call engine for the M0 telephony proof (spec §3.3, §3.7, §11).
 *
 * A live call is the prospect's real phone call, held in one Twilio
 * conference from the moment the vendor dials until the call ends. A
 * transfer brings one agent into that conference (direct) or parks the
 * caller in that agent's FIFO queue (queued). Every event is kept in
 * transfer_events so the owner sees the exact timeline.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('vendor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('conference_name', 64)->unique();
            $table->string('conference_sid', 64)->nullable();
            // browser = CRM softphone, phone = callback to the vendor's
            // mobile (M0.4), dialer = vendor's own dialer sends the
            // prospect to the shared DID with a transfer code (spec Q3).
            $table->string('vendor_mode', 10)->default('browser');
            $table->string('vendor_call_sid', 64)->nullable();
            $table->string('prospect_call_sid', 64)->nullable();
            $table->string('transfer_code', 8)->nullable();
            // dialing_vendor | dialing_prospect | awaiting_dialer | live | ended | failed
            $table->string('status', 20)->default('dialing_vendor');
            $table->boolean('vendor_connected')->default(false);
            $table->boolean('prospect_connected')->default(false);
            $table->boolean('prospect_on_hold')->default(false);
            // M0.8: ring the vendor back into the conference when a queued
            // call reaches the agent, so the warm intro can still happen.
            $table->boolean('recall_vendor')->default(false);
            $table->string('failure_reason')->nullable();
            $table->string('recording_url')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->index(['vendor_user_id', 'status']);
            $table->index(['status', 'created_at']);
            $table->index(['transfer_code']);
        });

        Schema::table('transfers', function (Blueprint $table) {
            $table->foreignId('live_call_id')->nullable()->after('id')->constrained('live_calls')->nullOnDelete();
            $table->string('transfer_type', 10)->default('direct')->after('status'); // direct | queued
            // Idempotency key sent by the vendor's browser: a retried click
            // returns the same transfer instead of creating a second one.
            $table->string('request_id', 64)->nullable()->unique()->after('transfer_type');
            $table->string('agent_call_sid', 64)->nullable()->after('external_call_id');
            $table->timestamp('ringing_at')->nullable()->after('reserved_at');
            $table->timestamp('joined_at')->nullable()->after('answered_at');
            $table->timestamp('vendor_left_at')->nullable()->after('joined_at');
            $table->timestamp('script_acknowledged_at')->nullable()->after('vendor_left_at');
            $table->index(['live_call_id', 'status']);
        });

        Schema::table('call_legs', function (Blueprint $table) {
            $table->foreignId('live_call_id')->nullable()->after('transfer_id')->constrained('live_calls')->cascadeOnDelete();
            $table->string('call_sid', 64)->nullable()->after('leg');
            $table->index(['call_sid']);
        });

        // call_legs now also belong to a live call before any transfer exists.
        Schema::table('call_legs', function (Blueprint $table) {
            $table->dropForeign(['transfer_id']);
        });

        Schema::table('call_legs', function (Blueprint $table) {
            $table->unsignedBigInteger('transfer_id')->nullable()->change();
            $table->foreign('transfer_id')->references('id')->on('transfers')->cascadeOnDelete();
        });

        Schema::create('transfer_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_call_id')->nullable()->constrained('live_calls')->cascadeOnDelete();
            $table->foreignId('transfer_id')->nullable()->constrained('transfers')->cascadeOnDelete();
            $table->string('event', 40);
            $table->string('detail')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['transfer_id', 'created_at']);
            $table->index(['live_call_id', 'created_at']);
        });

        Schema::table('agents', function (Blueprint $table) {
            // browser = CRM softphone (Twilio Voice SDK); phone = the
            // agent's own number on the user record.
            $table->string('endpoint', 10)->default('browser')->after('queue_capacity');
            $table->boolean('device_registered')->default(false)->after('endpoint');
            $table->timestamp('last_seen_at')->nullable()->after('device_registered');
        });

        Schema::table('one_time_secret_records', function (Blueprint $table) {
            // The share identifier, stored ENCRYPTED so only the server can
            // redeem it for the receiving agent. Never shown, logged or
            // flashed to anyone.
            $table->text('secret_identifier')->nullable()->after('provider_ref');
            $table->unsignedSmallInteger('attempts')->default(1)->after('redeemed_by');
        });

        // Presence is now Available | Break | Offline (set by the agent or
        // Owner); On Call / Reserved / Ringing are derived from live calls.
        DB::table('agents')->whereIn('status', ['Busy', 'Paused'])->update(['status' => 'Break']);
        DB::table('agents')->where('status', 'On Call')->update(['status' => 'Available']);

        // Transfers from the old flow have no live call and can never
        // finish; close them so they do not hold an agent's line forever.
        DB::table('transfers')
            ->whereIn('status', ['reserved', 'ringing', 'answered', 'joined'])
            ->update(['status' => 'cancelled', 'failure_reason' => 'Closed by the live-call engine upgrade.', 'ended_at' => now()]);
        DB::table('queue_entries')
            ->whereIn('status', ['waiting', 'ringing'])
            ->update(['status' => 'cancelled', 'cancel_reason' => 'Closed by the live-call engine upgrade.']);
    }

    public function down(): void
    {
        Schema::table('one_time_secret_records', function (Blueprint $table) {
            $table->dropColumn(['secret_identifier', 'attempts']);
        });

        Schema::table('agents', function (Blueprint $table) {
            $table->dropColumn(['endpoint', 'device_registered', 'last_seen_at']);
        });

        Schema::dropIfExists('transfer_events');

        Schema::table('call_legs', function (Blueprint $table) {
            $table->dropForeign(['live_call_id']);
            $table->dropIndex(['call_sid']);
            $table->dropColumn(['live_call_id', 'call_sid']);
        });

        Schema::table('transfers', function (Blueprint $table) {
            $table->dropForeign(['live_call_id']);
            $table->dropIndex(['live_call_id', 'status']);
            $table->dropUnique(['request_id']);
            $table->dropColumn([
                'live_call_id', 'transfer_type', 'request_id', 'agent_call_sid',
                'ringing_at', 'joined_at', 'vendor_left_at', 'script_acknowledged_at',
            ]);
        });

        Schema::dropIfExists('live_calls');
    }
};
