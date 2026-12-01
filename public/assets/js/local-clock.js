/*
 * Local business clock.
 *
 * The server renders the current time for Africa/Kampala into [data-clock-seed]
 * as an ISO timestamp with its offset. This script measures the difference
 * between that and the device clock once, then renders the *business* time at
 * a fixed one-minute cadence. A laptop set to the wrong timezone — or the wrong
 * time — still shows what "today" means for the landlord.
 *
 * No inline script, so the page's CSP needs no nonce for this behaviour.
 */
(function () {
    'use strict';

    var clocks = document.querySelectorAll('[data-clock]');
    if (!clocks.length) {
        return;
    }

    var seedNode = document.querySelector('[data-clock-seed]');
    var seed = seedNode ? Date.parse(seedNode.textContent) : NaN;
    var offset = isNaN(seed) ? 0 : seed - Date.now();
    var timer = null;

    var formatter;
    try {
        formatter = new Intl.DateTimeFormat('en-GB', {
            timeZone: 'Africa/Kampala',
            hour: '2-digit',
            minute: '2-digit',
            hour12: false
        });
    } catch (error) {
        formatter = null;
    }

    function pad(value) {
        return value < 10 ? '0' + value : String(value);
    }

    function render() {
        var now = new Date(Date.now() + offset);
        var text;

        if (formatter) {
            text = formatter.format(now);
            // Intl can emit "24:05" just after midnight in some engines.
            if (text.indexOf('24:') === 0) {
                text = '00:' + text.slice(3);
            }
        } else {
            text = pad(now.getUTCHours()) + ':' + pad(now.getUTCMinutes());
        }

        for (var i = 0; i < clocks.length; i++) {
            clocks[i].textContent = text;
        }
    }

    function start() {
        if (timer !== null) {
            return;
        }
        render();
        // 20s keeps the minute boundary within a one-fifth minute without
        // waking the CPU every second.
        timer = window.setInterval(render, 20000);
    }

    function stop() {
        if (timer === null) {
            return;
        }
        window.clearInterval(timer);
        timer = null;
    }

    start();

    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            stop();
        } else {
            start();
        }
    });
})();
