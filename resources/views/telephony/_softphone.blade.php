{{--
    Browser softphone (Twilio Voice JS SDK 2.x). Incoming calls only: the
    server adds every leg to the call's conference, so the browser never
    dials anyone by itself. window.GSPhone is shared by the Vendor Desk
    (auto-answers its own callback) and the Closer Workstation (rings).
--}}
@push('scripts')
@if ($twilioLive)
    <script src="https://cdn.jsdelivr.net/npm/@@twilio/voice-sdk@2.19.1/dist/twilio.min.js"></script>
@endif
<script>
    window.GSPhone = (function () {
        let device = null;
        let current = null;
        let options = {};

        function report(state, message) {
            if (typeof options.onStatus === 'function') {
                options.onStatus(state, message || '');
            }
        }

        async function fetchToken() {
            const response = await fetch(options.tokenUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const data = await response.json();

            if (!response.ok) {
                throw new Error(data.message || 'Could not get a softphone token.');
            }

            return data;
        }

        function attach(call) {
            current = call;

            const ended = function () {
                current = null;
                report('ready');

                if (typeof options.onCallEnd === 'function') {
                    options.onCallEnd();
                }
            };

            call.on('disconnect', ended);
            call.on('cancel', ended);
            call.on('reject', ended);
            call.on('error', function (error) { report('error', error.message); });
        }

        async function init(config) {
            options = config || {};

            if (!options.live) {
                report('demo');

                return;
            }

            if (!window.Twilio || !window.Twilio.Device) {
                report('error', 'The softphone library could not load. Check the internet connection.');

                return;
            }

            report('connecting');

            try {
                if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
                    const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                    stream.getTracks().forEach(function (track) { track.stop(); });
                }
            } catch (error) {
                report('error', 'Microphone access is blocked. Allow the microphone for this site and reload.');

                return;
            }

            try {
                const token = await fetchToken();

                device = new window.Twilio.Device(token.token, { closeProtection: true, codecPreferences: ['opus', 'pcmu'] });
                device.on('registered', function () { report('ready'); });
                device.on('unregistered', function () { report('offline'); });
                device.on('error', function (error) { report('error', error.message); });
                device.on('incoming', function (call) {
                    attach(call);

                    if (typeof options.onIncoming === 'function') {
                        options.onIncoming(call);
                    } else {
                        call.accept();
                        report('in-call');
                    }
                });
                device.on('tokenWillExpire', async function () {
                    try {
                        const fresh = await fetchToken();
                        device.updateToken(fresh.token);
                    } catch (error) {
                        report('error', error.message);
                    }
                });

                await device.register();
            } catch (error) {
                report('error', error.message);
            }
        }

        return {
            init: init,
            accept: function () { if (current) { current.accept(); report('in-call'); } },
            reject: function () { if (current) { current.reject(); current = null; report('ready'); } },
            hangup: function () { if (current) { current.disconnect(); } },
            toggleMute: function () { if (current) { current.mute(!current.isMuted()); return current.isMuted(); } return false; },
            isMuted: function () { return current ? current.isMuted() : false; },
            hasCall: function () { return current !== null; },
            registered: function () { return device !== null && device.state === 'registered'; },
        };
    })();

    window.GSApi = {
        csrf: document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
        async get(url) {
            const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });

            if (response.status === 401 || response.status === 419) {
                window.location.reload();
            }

            return response.json();
        },
        async post(url, body) {
            const response = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': this.csrf },
                body: JSON.stringify(body || {}),
            });
            const data = await response.json().catch(function () { return {}; });

            if (!response.ok) {
                const firstError = data.errors ? Object.values(data.errors)[0][0] : null;
                throw new Error(firstError || data.message || 'Request failed.');
            }

            return data;
        },
        toast(message, icon) {
            if (window.Swal) {
                window.Swal.fire({ toast: true, position: 'top-end', timer: 3500, showConfirmButton: false, icon: icon || 'success', title: message });
            }
        },
        fail(error) {
            if (window.Swal) {
                window.Swal.fire({ icon: 'error', title: 'Not done', text: error.message || String(error), confirmButtonColor: '#c9a227' });
            } else {
                alert(error.message || error);
            }
        },
        esc(value) {
            return String(value === null || value === undefined ? '' : value).replace(/[&<>"']/g, function (c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        },
        clock(since, now) {
            if (!since) { return '—'; }
            const seconds = Math.max(0, Math.floor(((now || Date.now()) - new Date(since).getTime()) / 1000));
            const m = Math.floor(seconds / 60);
            const s = String(seconds % 60).padStart(2, '0');

            return m >= 60 ? Math.floor(m / 60) + ':' + String(m % 60).padStart(2, '0') + ':' + s : String(m).padStart(2, '0') + ':' + s;
        },
        softphonePill(element, state, message) {
            const map = {
                demo: ['warn', 'Demo mode — no real calls'],
                connecting: ['warn', 'Softphone connecting…'],
                ready: ['ok', 'Softphone ready'],
                'in-call': ['live', 'On a call'],
                offline: ['bad', 'Softphone offline'],
                error: ['bad', 'Softphone error'],
            };
            const entry = map[state] || map.offline;
            element.innerHTML = '<span class="tel-dot ' + entry[0] + '"></span>' + this.esc(entry[1]);
            element.title = message || '';
        },
    };
</script>
@endpush
