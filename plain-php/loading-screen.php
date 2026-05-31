<style>
    :root {
        --rim-system-font: "Times New Roman", Times, serif;
    }

    html,
    body,
    body *:not(.bi):not([class^="bi-"]):not([class*=" bi-"]) {
        font-family: var(--rim-system-font) !important;
    }

    button,
    input,
    select,
    textarea,
    .btn,
    .form-control,
    .form-select,
    .dropdown-menu,
    .modal,
    .table {
        font-family: var(--rim-system-font) !important;
    }

    .bi,
    .bi::before,
    [class^="bi-"]::before,
    [class*=" bi-"]::before {
        font-family: "bootstrap-icons" !important;
    }

    body.is-loading {
        overflow: hidden;
    }

    .loading-screen {
        position: fixed;
        inset: 0;
        z-index: 9999;
        display: flex;
        align-items: center;
        justify-content: center;
        background:
            radial-gradient(circle at center, rgba(19, 24, 54, 0.18), transparent 42%),
            #05071a;
        color: #f4f1e8;
        transition: opacity 0.35s ease, visibility 0.35s ease;
    }

    .loading-screen.is-hidden {
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
    }

    .loading-card {
        width: min(100%, 560px);
        padding: 2rem 1.5rem;
        text-align: center;
    }

    .loading-brand {
        display: inline-flex;
        align-items: center;
        gap: 0.9rem;
        font-family: "Times New Roman", Times, serif;
        font-size: clamp(1.2rem, 3vw, 2rem);
        letter-spacing: 0.12em;
        text-transform: uppercase;
        color: #fbf7ef;
        text-shadow: 0 0 18px rgba(255, 255, 255, 0.06);
    }

    .loading-mark {
        width: 42px;
        height: 34px;
        background: url('images/logo.png') center/contain no-repeat;
        filter: drop-shadow(0 0 10px rgba(255, 255, 255, 0.12));
        flex: 0 0 auto;
    }

    .loading-bar {
        width: min(100%, 340px);
        height: 6px;
        margin: 1.8rem auto 1.7rem;
        border-radius: 999px;
        background: #25334f;
        overflow: hidden;
        position: relative;
    }

    .loading-bar::before {
        content: '';
        position: absolute;
        inset: 0;
        width: 55%;
        background: linear-gradient(90deg, #d39a2d, #efc15f, #d39a2d);
        border-radius: inherit;
        animation: loading-sweep 1.3s ease-in-out infinite;
    }

    .loading-text {
        margin: 0;
        font-family: "Times New Roman", Times, serif;
        font-size: 0.85rem;
        color: rgba(228, 232, 246, 0.58);
    }

    .loading-text strong {
        color: #f8f6f1;
        font-weight: 400;
    }

    .loading-subtext {
        margin: 0.6rem 0 0;
        font-family: "Times New Roman", Times, serif;
        font-size: 0.75rem;
        color: rgba(228, 232, 246, 0.4);
        min-height: 1.1em;
    }

    @keyframes loading-sweep {
        0% { transform: translateX(-38%); }
        50% { transform: translateX(55%); }
        100% { transform: translateX(-38%); }
    }

    body.is-alert-open {
        overflow: hidden;
    }

    .rim-alert-overlay {
        position: fixed;
        inset: 0;
        z-index: 10000;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 1rem;
        background: rgba(15, 23, 42, 0.58);
        backdrop-filter: blur(5px);
    }

    .rim-alert-overlay.is-open {
        display: flex;
    }

    .rim-alert-dialog {
        width: min(100%, 440px);
        border: 1px solid rgba(226, 232, 240, 0.92);
        border-radius: 16px;
        background: #ffffff;
        color: #111827;
        box-shadow: 0 28px 80px rgba(15, 23, 42, 0.32);
        overflow: hidden;
        transform: translateY(8px) scale(0.98);
        opacity: 0;
        animation: rim-alert-in 160ms ease forwards;
    }

    .rim-alert-header {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        padding: 1.05rem 1.15rem 0.65rem;
    }

    .rim-alert-icon {
        width: 38px;
        height: 38px;
        border-radius: 999px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 auto;
        background: #ecfdf5;
        color: #15803d;
        border: 1px solid #bbf7d0;
        font-weight: 900;
    }

    .rim-alert-title {
        margin: 0;
        font-size: 1.02rem;
        font-weight: 800;
        color: #0f172a;
    }

    .rim-alert-message {
        margin: 0;
        padding: 0 1.15rem 1.05rem;
        color: #475569;
        font-size: 0.95rem;
        line-height: 1.55;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
    }

    .rim-alert-actions {
        display: flex;
        justify-content: flex-end;
        gap: 0.65rem;
        padding: 0.85rem 1.15rem 1.05rem;
        background: #f8fafc;
        border-top: 1px solid #e5e7eb;
    }

    .rim-alert-button {
        min-width: 84px;
        min-height: 40px;
        border: 0;
        border-radius: 9px;
        background: #111827;
        color: #ffffff;
        font-weight: 800;
        padding: 0.55rem 1rem;
        cursor: pointer;
        transition: transform 120ms ease, background 120ms ease;
    }

    .rim-alert-button.secondary {
        background: #ffffff;
        color: #334155;
        border: 1px solid #cbd5e1;
    }

    .rim-alert-button:hover,
    .rim-alert-button:focus {
        background: #166534;
        transform: translateY(-1px);
        outline: none;
    }

    .rim-alert-button.secondary:hover,
    .rim-alert-button.secondary:focus {
        background: #f1f5f9;
        color: #0f172a;
    }

    @keyframes rim-alert-in {
        to {
            transform: translateY(0) scale(1);
            opacity: 1;
        }
    }
</style>

<div class="loading-screen" id="loadingScreen" aria-live="polite" aria-busy="true">
    <div class="loading-card">
        <div class="loading-brand"><span class="loading-mark" aria-hidden="true"></span><span>RIM EVENT BOOKING</span></div>
        <div class="loading-bar" aria-hidden="true"></div>
        <p class="loading-text"><strong>Loading system...</strong></p>
        <p class="loading-subtext" id="loadingSubtext"></p>
    </div>
</div>

<div class="rim-alert-overlay" id="rimAlertOverlay" aria-hidden="true">
    <div class="rim-alert-dialog" role="alertdialog" aria-modal="true" aria-labelledby="rimAlertTitle" aria-describedby="rimAlertMessage">
        <div class="rim-alert-header">
            <span class="rim-alert-icon" aria-hidden="true">!</span>
            <h2 class="rim-alert-title" id="rimAlertTitle">RIM Event Booking</h2>
        </div>
        <p class="rim-alert-message" id="rimAlertMessage"></p>
        <div class="rim-alert-actions">
            <button class="rim-alert-button secondary" type="button" id="rimAlertCancel" hidden>Cancel</button>
            <button class="rim-alert-button" type="button" id="rimAlertOk">OK</button>
        </div>
    </div>
</div>

<script>
    (function () {
        var loadingScreen = document.getElementById('loadingScreen');
        var loadingSubtext = document.getElementById('loadingSubtext');
        var alertOverlay = document.getElementById('rimAlertOverlay');
        var alertMessage = document.getElementById('rimAlertMessage');
        var alertOk = document.getElementById('rimAlertOk');
        var alertCancel = document.getElementById('rimAlertCancel');
        var alertQueue = [];
        var alertOpen = false;
        var alertResolver = null;
        var alertMode = 'alert';

        function closeRimAlert(result) {
            if (!alertOverlay) {
                return;
            }

            alertOverlay.classList.remove('is-open');
            alertOverlay.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('is-alert-open');
            alertOpen = false;

            if (alertResolver) {
                alertResolver(!!result);
                alertResolver = null;
            }

            if (alertQueue.length > 0) {
                setTimeout(function () {
                    showRimAlert(alertQueue.shift());
                }, 80);
            }
        }

        function showRimAlert(message) {
            if (!alertOverlay || !alertMessage || !alertOk) {
                return;
            }

            if (alertOpen) {
                alertQueue.push(message);
                return;
            }

            alertOpen = true;
            alertMode = 'alert';
            alertMessage.textContent = String(message || '');
            if (alertCancel) {
                alertCancel.hidden = true;
            }
            if (alertOk) {
                alertOk.textContent = 'OK';
            }
            alertOverlay.classList.add('is-open');
            alertOverlay.setAttribute('aria-hidden', 'false');
            document.body.classList.add('is-alert-open');

            setTimeout(function () {
                alertOk.focus();
            }, 30);
        }

        function showRimConfirm(message) {
            if (!alertOverlay || !alertMessage || !alertOk || !alertCancel) {
                return Promise.resolve(window.confirm(String(message || '')));
            }

            if (alertOpen) {
                return Promise.resolve(false);
            }

            alertOpen = true;
            alertMode = 'confirm';
            alertMessage.textContent = String(message || '');
            alertCancel.hidden = false;
            alertOk.textContent = 'Confirm';
            alertOverlay.classList.add('is-open');
            alertOverlay.setAttribute('aria-hidden', 'false');
            document.body.classList.add('is-alert-open');

            setTimeout(function () {
                alertOk.focus();
            }, 30);

            return new Promise(function (resolve) {
                alertResolver = resolve;
            });
        }

        window.rimAlert = showRimAlert;
        window.rimConfirm = showRimConfirm;
        window.alert = function (message) {
            showRimAlert(message);
        };

        if (alertOk) {
            alertOk.addEventListener('click', function () {
                closeRimAlert(alertMode === 'confirm');
            });
        }

        if (alertCancel) {
            alertCancel.addEventListener('click', function () {
                closeRimAlert(false);
            });
        }

        if (alertOverlay) {
            alertOverlay.addEventListener('click', function (event) {
                if (event.target === alertOverlay) {
                    closeRimAlert(false);
                }
            });
        }

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && alertOpen) {
                closeRimAlert(false);
            }
        });

        function showOfflineState() {
            document.body.classList.add('is-loading');
            if (loadingSubtext) {
                loadingSubtext.textContent = 'Internet connection is unavailable. Retrying...';
            }
        }

        function hideLoadingScreen() {
            if (!loadingScreen) {
                return;
            }

            loadingScreen.classList.add('is-hidden');
            document.body.classList.remove('is-loading');
        }

        document.body.classList.add('is-loading');

        if (!navigator.onLine) {
            showOfflineState();
        }

        window.addEventListener('online', function () {
            if (loadingSubtext) {
                loadingSubtext.textContent = '';
            }
        });

        window.addEventListener('offline', showOfflineState);
        window.addEventListener('load', function () {
            try {
                if (navigator.onLine) {
                    hideLoadingScreen();
                } else {
                    showOfflineState();
                }
            } catch (e) {
                // fallthrough to ensure loading screen is hidden eventually
            }
        });

        // Fallback: ensure loading screen is hidden after 2s in case
        // the load event or scripts fail and leave the overlay visible.
        setTimeout(function () {
            try {
                hideLoadingScreen();
            } catch (e) {
                // nothing we can do
            }
        }, 2000);
    })();
</script>
