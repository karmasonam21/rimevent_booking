<?php
if (defined('RIM_CHATBOT_WIDGET_RENDERED')) {
    return;
}

define('RIM_CHATBOT_WIDGET_RENDERED', true);
?>
<link rel="stylesheet" href="chatbot-widget.css?v=20260526">

<div class="rim-chatbot" data-rim-chatbot>
    <button class="rim-chatbot-toggle" type="button" aria-label="Open RIM booking assistant" aria-expanded="false">
        <span class="rim-chatbot-toggle-icon"><i class="bi bi-chat-dots-fill"></i></span>
        <span class="rim-chatbot-toggle-pulse"></span>
    </button>

    <section class="rim-chatbot-panel" aria-label="RIM Event Booking Assistant" hidden>
        <header class="rim-chatbot-header">
            <div class="rim-chatbot-brand">
                <span class="rim-chatbot-avatar"><i class="bi bi-person-workspace"></i></span>
                <div>
                    <p class="rim-chatbot-title">RIM Assistant</p>
                    <p class="rim-chatbot-status"><span></span> Guided booking help</p>
                </div>
            </div>
            <button class="rim-chatbot-minimize" type="button" aria-label="Minimize assistant">
                <i class="bi bi-dash-lg"></i>
            </button>
        </header>

        <div class="rim-chatbot-body" data-chatbot-body aria-live="polite"></div>

        <footer class="rim-chatbot-footer">
            <button class="rim-chatbot-control" type="button" data-chatbot-back>
                <i class="bi bi-arrow-left"></i>
                <span>Back</span>
            </button>
            <button class="rim-chatbot-control" type="button" data-chatbot-menu>
                <i class="bi bi-house-door"></i>
                <span>Main Menu</span>
            </button>
        </footer>
    </section>
</div>

<script src="chatbot-widget.js?v=20260526" defer></script>
