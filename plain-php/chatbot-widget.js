(function () {
    "use strict";

    const flow = {
        main: {
            question: "Hello, welcome to RIM Event Booking Assistant. How can I help you today?",
            options: [
                { label: "Book a Hall", icon: "bi-calendar-plus", next: "bookHall" },
                { label: "Check Booking Status", icon: "bi-search", next: "bookingStatus" },
                { label: "Payment Information", icon: "bi-credit-card", next: "paymentInfo" },
                { label: "Event Information", icon: "bi-calendar-event", next: "eventInfo" },
                { label: "Contact Admin", icon: "bi-headset", next: "contactAdmin" }
            ]
        },
        bookHall: {
            question: "Which hall would you like to book?",
            options: [
                { label: "Conference Hall", icon: "bi-building", next: "hallConference" },
                { label: "Seminar Hall", icon: "bi-easel2", next: "hallSeminar" },
                { label: "Auditorium", icon: "bi-mic", next: "hallAuditorium" },
                { label: "Meeting Room", icon: "bi-people", next: "hallMeeting" },
                { label: "View All Halls", icon: "bi-grid", href: "halls.php" }
            ]
        },
        hallConference: {
            question: "What would you like to know about Conference Hall booking?",
            options: [
                { label: "Hall Capacity", icon: "bi-person-lines-fill", next: "capacityInfo" },
                { label: "Available Dates", icon: "bi-calendar-check", href: "halls.php" },
                { label: "Booking Charges", icon: "bi-cash-coin", next: "chargesInfo" },
                { label: "Facilities Included", icon: "bi-projector", next: "facilitiesInfo" },
                { label: "Proceed to Booking", icon: "bi-arrow-right-circle", next: "bookingAction" }
            ]
        },
        hallSeminar: {
            question: "What would you like to know about Seminar Hall booking?",
            options: [
                { label: "Seating Setup", icon: "bi-layout-text-window", next: "facilitiesInfo" },
                { label: "Available Dates", icon: "bi-calendar-check", href: "halls.php" },
                { label: "Booking Charges", icon: "bi-cash-coin", next: "chargesInfo" },
                { label: "Facilities Included", icon: "bi-projector", next: "facilitiesInfo" },
                { label: "Proceed to Booking", icon: "bi-arrow-right-circle", next: "bookingAction" }
            ]
        },
        hallAuditorium: {
            question: "What would you like to know about Auditorium booking?",
            options: [
                { label: "Audience Capacity", icon: "bi-person-lines-fill", next: "capacityInfo" },
                { label: "Available Dates", icon: "bi-calendar-check", href: "halls.php" },
                { label: "Stage Facilities", icon: "bi-speaker", next: "facilitiesInfo" },
                { label: "Booking Charges", icon: "bi-cash-coin", next: "chargesInfo" },
                { label: "Proceed to Booking", icon: "bi-arrow-right-circle", next: "bookingAction" }
            ]
        },
        hallMeeting: {
            question: "What would you like to know about Meeting Room booking?",
            options: [
                { label: "Room Capacity", icon: "bi-person-lines-fill", next: "capacityInfo" },
                { label: "Available Dates", icon: "bi-calendar-check", href: "halls.php" },
                { label: "Booking Charges", icon: "bi-cash-coin", next: "chargesInfo" },
                { label: "Facilities Included", icon: "bi-projector", next: "facilitiesInfo" },
                { label: "Proceed to Booking", icon: "bi-arrow-right-circle", next: "bookingAction" }
            ]
        },
        bookingAction: {
            question: "Please select your next action.",
            options: [
                { label: "Go to Booking Form", icon: "bi-file-earmark-plus", href: "book.php" },
                { label: "View Payment Rules", icon: "bi-receipt", next: "paymentRules" },
                { label: "Contact Accountant", icon: "bi-person-vcard", next: "accountantContact" },
                { label: "Check My Bookings", icon: "bi-clipboard-check", href: "my-bookings.php" }
            ]
        },
        bookingStatus: {
            question: "How would you like to check your booking status?",
            options: [
                { label: "Open My Bookings", icon: "bi-clipboard-check", href: "my-bookings.php" },
                { label: "Check Notifications", icon: "bi-bell", href: "notifications-page.php" },
                { label: "View Dashboard", icon: "bi-speedometer2", href: "user-dashboard.php" },
                { label: "Need Login Help", icon: "bi-box-arrow-in-right", href: "login.php" }
            ]
        },
        paymentInfo: {
            question: "What payment information do you need?",
            options: [
                { label: "Payment Rules", icon: "bi-receipt", next: "paymentRules" },
                { label: "Refund Information", icon: "bi-arrow-counterclockwise", next: "refundInfo" },
                { label: "Upload Payment Proof", icon: "bi-cloud-upload", href: "my-bookings.php" },
                { label: "Contact Accountant", icon: "bi-person-vcard", next: "accountantContact" }
            ]
        },
        eventInfo: {
            question: "What event information would you like to view?",
            options: [
                { label: "Upcoming Events", icon: "bi-calendar-week", href: "events.php" },
                { label: "Hall Locations", icon: "bi-geo-alt", href: "location.php" },
                { label: "Browse Halls", icon: "bi-grid", href: "halls.php" },
                { label: "Booking Process", icon: "bi-list-check", next: "bookingProcess" }
            ]
        },
        contactAdmin: {
            question: "Who would you like to contact?",
            options: [
                { label: "Admin Office", icon: "bi-headset", href: "contact.php" },
                { label: "Accountant", icon: "bi-person-vcard", next: "accountantContact" },
                { label: "Report an Issue", icon: "bi-flag", href: "report.php" },
                { label: "RIM Contact Page", icon: "bi-envelope", href: "contact.php" }
            ]
        },
        capacityInfo: {
            question: "Hall capacity depends on the selected venue and seating layout. What would you like to do next?",
            options: [
                { label: "View Hall Details", icon: "bi-building", href: "halls.php" },
                { label: "Check Availability", icon: "bi-calendar-check", href: "halls.php" },
                { label: "Proceed to Booking", icon: "bi-arrow-right-circle", next: "bookingAction" },
                { label: "Compare Other Halls", icon: "bi-grid", href: "halls.php" }
            ]
        },
        chargesInfo: {
            question: "Booking charges are shown with each hall and may depend on user type and event needs. Choose the next step.",
            options: [
                { label: "View Hall Charges", icon: "bi-cash-coin", href: "halls.php" },
                { label: "Payment Rules", icon: "bi-receipt", next: "paymentRules" },
                { label: "Contact Accountant", icon: "bi-person-vcard", next: "accountantContact" },
                { label: "Proceed to Booking", icon: "bi-arrow-right-circle", next: "bookingAction" }
            ]
        },
        facilitiesInfo: {
            question: "Most venues may include seating, display support, sound support, and basic event facilities based on the hall. What next?",
            options: [
                { label: "View Facilities", icon: "bi-projector", href: "halls.php" },
                { label: "Check Availability", icon: "bi-calendar-check", href: "halls.php" },
                { label: "Proceed to Booking", icon: "bi-arrow-right-circle", next: "bookingAction" },
                { label: "Contact Admin", icon: "bi-headset", next: "contactAdmin" }
            ]
        },
        paymentRules: {
            question: "Payments are handled through the booking workflow after submission or approval. Select your next action.",
            options: [
                { label: "Open My Bookings", icon: "bi-clipboard-check", href: "my-bookings.php" },
                { label: "Upload Payment Proof", icon: "bi-cloud-upload", href: "my-bookings.php" },
                { label: "Ask Accountant", icon: "bi-person-vcard", next: "accountantContact" },
                { label: "Start a Booking", icon: "bi-calendar-plus", next: "bookHall" }
            ]
        },
        refundInfo: {
            question: "Refunds and payment corrections are reviewed by the finance team. How would you like to continue?",
            options: [
                { label: "View My Bookings", icon: "bi-clipboard-check", href: "my-bookings.php" },
                { label: "Contact Accountant", icon: "bi-person-vcard", next: "accountantContact" },
                { label: "Contact Admin", icon: "bi-headset", href: "contact.php" },
                { label: "Payment Rules", icon: "bi-receipt", next: "paymentRules" }
            ]
        },
        accountantContact: {
            question: "For payment or receipt support, please choose one of these actions.",
            options: [
                { label: "Open Contact Page", icon: "bi-envelope", href: "contact.php" },
                { label: "View My Bookings", icon: "bi-clipboard-check", href: "my-bookings.php" },
                { label: "Payment Rules", icon: "bi-receipt", next: "paymentRules" },
                { label: "Report Payment Issue", icon: "bi-flag", href: "report.php" }
            ]
        },
        bookingProcess: {
            question: "The booking process is: browse halls, check availability, submit booking, complete payment, then wait for approval.",
            options: [
                { label: "Browse Halls", icon: "bi-grid", href: "halls.php" },
                { label: "Start Booking", icon: "bi-calendar-plus", next: "bookHall" },
                { label: "Check My Bookings", icon: "bi-clipboard-check", href: "my-bookings.php" },
                { label: "Contact Admin", icon: "bi-headset", next: "contactAdmin" }
            ]
        }
    };

    const root = document.querySelector("[data-rim-chatbot]");
    if (!root) {
        return;
    }

    if (root.parentElement !== document.body) {
        document.body.appendChild(root);
    }

    const toggle = root.querySelector(".rim-chatbot-toggle");
    const panel = root.querySelector(".rim-chatbot-panel");
    const body = root.querySelector("[data-chatbot-body]");
    const backButton = root.querySelector("[data-chatbot-back]");
    const menuButton = root.querySelector("[data-chatbot-menu]");
    const minimizeButton = root.querySelector(".rim-chatbot-minimize");

    let currentStep = "main";
    let history = [];
    let isTransitioning = false;

    function openPanel() {
        panel.hidden = false;
        toggle.setAttribute("aria-expanded", "true");
        toggle.setAttribute("aria-label", "Close RIM booking assistant");
        renderStep(currentStep, false);
    }

    function closePanel() {
        panel.hidden = true;
        toggle.setAttribute("aria-expanded", "false");
        toggle.setAttribute("aria-label", "Open RIM booking assistant");
    }

    function scrollLatest() {
        body.scrollTo({ top: body.scrollHeight, behavior: "smooth" });
    }

    function renderTyping() {
        body.innerHTML = [
            '<div class="rim-chatbot-typing">',
            '<span>Bot is typing</span>',
            '<span class="rim-chatbot-dots"><span></span><span></span><span></span></span>',
            '</div>'
        ].join("");
        scrollLatest();
    }

    function renderStep(stepKey, withTyping) {
        const isDirectAnswer = typeof stepKey === "object";
        const step = isDirectAnswer ? stepKey : (flow[stepKey] || flow.main);
        currentStep = isDirectAnswer ? (history[history.length - 1] || "main") : (flow[stepKey] ? stepKey : "main");
        backButton.disabled = history.length === 0 || currentStep === "main";
        menuButton.disabled = currentStep === "main";

        const showCard = function () {
            body.innerHTML = createStepMarkup(step);
            bindOptions();
            scrollLatest();
            isTransitioning = false;
        };

        if (withTyping) {
            isTransitioning = true;
            renderTyping();
            window.setTimeout(showCard, 520);
            return;
        }

        showCard();
    }

    function createStepMarkup(step) {
        const options = step.options.map(function (option) {
            return [
                '<button class="rim-chatbot-option" type="button" data-next="',
                escapeAttr(option.next || ""),
                '" data-href="',
                escapeAttr(option.href || ""),
                '">',
                '<span class="rim-chatbot-option-icon"><i class="bi ',
                escapeAttr(option.icon || "bi-circle"),
                '"></i></span>',
                '<span class="rim-chatbot-option-text">',
                escapeHtml(option.label),
                '</span>',
                '<span class="rim-chatbot-option-arrow"><i class="bi bi-chevron-right"></i></span>',
                '</button>'
            ].join("");
        }).join("");

        return [
            '<div class="rim-chatbot-card">',
            '<div class="rim-chatbot-message">',
            '<span class="rim-chatbot-message-icon"><i class="bi bi-robot"></i></span>',
            '<div class="rim-chatbot-bubble">',
            '<p>',
            escapeHtml(step.question),
            '</p>',
            '<div class="rim-chatbot-options">',
            options,
            '</div>',
            '</div>',
            '</div>',
            '</div>'
        ].join("");
    }

    function bindOptions() {
        body.querySelectorAll(".rim-chatbot-option").forEach(function (button) {
            button.addEventListener("click", function () {
                if (isTransitioning) {
                    return;
                }

                body.querySelectorAll(".rim-chatbot-option").forEach(function (option) {
                    option.disabled = true;
                });
                button.classList.add("is-selected");

                const href = button.getAttribute("data-href");
                const next = button.getAttribute("data-next");

                window.setTimeout(function () {
                    if (href) {
                        history.push(currentStep);
                        renderStep(createDirectAnswerStep(href, button.textContent.trim()), true);
                        return;
                    }

                    if (next && flow[next]) {
                        history.push(currentStep);
                        renderStep(next, true);
                    }
                }, 230);
            });
        });
    }

    function createDirectAnswerStep(href, label) {
        const normalizedLabel = label.toLowerCase();
        let answer = "I will keep you here in the assistant. Please choose one of the guided options below for the next step.";

        if (href.indexOf("halls.php") !== -1) {
            answer = "RIM halls can be reviewed by capacity, facilities, charges, and availability. Choose capacity or facilities for a quick answer, or proceed to booking when you are ready.";
        } else if (href.indexOf("book.php") !== -1) {
            answer = "To book a hall, select the hall, choose your event date, add event and contact details, review charges, then submit the request for approval.";
        } else if (href.indexOf("my-bookings.php") !== -1) {
            answer = "Your booking status normally shows whether the request is pending, approved, rejected, payment pending, or completed. Payment proof and updates are managed from your booking record.";
        } else if (href.indexOf("notifications") !== -1) {
            answer = "Notifications alert you about booking approval, rejection, payment updates, admin messages, and other booking-related changes.";
        } else if (href.indexOf("dashboard") !== -1) {
            answer = "The dashboard summarizes your bookings, recent activity, notifications, and quick actions related to your account.";
        } else if (href.indexOf("login.php") !== -1) {
            answer = "If you cannot access booking features, log in with your registered email and password. Use forgot password if you need to reset access.";
        } else if (href.indexOf("events.php") !== -1) {
            answer = "Event information includes upcoming public events, date, venue, organizer details, and event status when available.";
        } else if (href.indexOf("location.php") !== -1) {
            answer = "RIM is located at Semtokha, Thimphu, Bhutan. Hall locations are managed inside the booking system for each venue.";
        } else if (href.indexOf("contact.php") !== -1) {
            answer = "For admin support, contact RIM through the official contact details: phone 975 351014 or email riminfo@rim.edu.bt.";
        } else if (href.indexOf("report.php") !== -1) {
            answer = "For an issue report, include the booking or payment reference, a short description, and any evidence so the admin team can review it.";
        }

        if (normalizedLabel.indexOf("available") !== -1) {
            answer = "Available dates depend on existing bookings and hall status. Select a hall and event date in the booking process to confirm availability.";
        } else if (normalizedLabel.indexOf("payment proof") !== -1 || normalizedLabel.indexOf("upload") !== -1) {
            answer = "Payment proof should be uploaded against the relevant booking after payment. Use a clear receipt image or document with the correct amount and reference.";
        }

        return {
            question: answer,
            options: [
                { label: "Book a Hall", icon: "bi-calendar-plus", next: "bookHall" },
                { label: "Payment Information", icon: "bi-credit-card", next: "paymentInfo" },
                { label: "Check Booking Status", icon: "bi-search", next: "bookingStatus" },
                { label: "Contact Admin", icon: "bi-headset", next: "contactAdmin" }
            ]
        };
    }

    function goBack() {
        if (isTransitioning || history.length === 0) {
            return;
        }

        const previousStep = history.pop();
        renderStep(previousStep, true);
    }

    function goMain() {
        if (isTransitioning || currentStep === "main") {
            return;
        }

        history = [];
        renderStep("main", true);
    }

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    function escapeAttr(value) {
        return escapeHtml(value);
    }

    toggle.addEventListener("click", function () {
        if (panel.hidden) {
            openPanel();
        } else {
            closePanel();
        }
    });

    minimizeButton.addEventListener("click", closePanel);
    backButton.addEventListener("click", goBack);
    menuButton.addEventListener("click", goMain);
})();
