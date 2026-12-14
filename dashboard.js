const dashboardSidebar = document.getElementById("dashboardSidebar");
const sidebarToggle = document.getElementById("sidebarToggle");
const sidebarBackdrop = document.getElementById("sidebarBackdrop");
const sidebarLinks = document.querySelectorAll(".sidebar-link");

function setSidebarOpen(isOpen) {
    dashboardSidebar.classList.toggle("is-open", isOpen);
    sidebarBackdrop.hidden = !isOpen;
    sidebarToggle.setAttribute("aria-expanded", String(isOpen));
    sidebarToggle.setAttribute("aria-label", isOpen ? "Tutup menu" : "Buka menu");
}

sidebarToggle.addEventListener("click", () => {
    setSidebarOpen(!dashboardSidebar.classList.contains("is-open"));
});

sidebarBackdrop.addEventListener("click", () => {
    setSidebarOpen(false);
});

sidebarLinks.forEach((link) => {
    link.addEventListener("click", () => {
        sidebarLinks.forEach((item) => item.classList.remove("is-active"));
        link.classList.add("is-active");
        setSidebarOpen(false);
    });
});

const currentDateLabel = document.getElementById("currentDateLabel");
const currentDate = new Date();
currentDateLabel.textContent = new Intl.DateTimeFormat("id-ID", {
    weekday: "long",
    day: "numeric",
    month: "long"
}).format(currentDate);

const streakCalendar = document.getElementById("streakCalendar");
const streakMonthLabel = document.getElementById("streakMonthLabel");
const calendarYear = currentDate.getFullYear();
const calendarMonth = currentDate.getMonth();
const firstWeekday = new Date(calendarYear, calendarMonth, 1).getDay();
const daysInMonth = new Date(calendarYear, calendarMonth + 1, 0).getDate();
const weekdays = ["Min", "Sen", "Sel", "Rab", "Kam", "Jum", "Sab"];

streakMonthLabel.textContent = new Intl.DateTimeFormat("id-ID", {
    month: "long",
    year: "numeric"
}).format(currentDate);

weekdays.forEach((weekday) => {
    const weekdayLabel = document.createElement("span");
    weekdayLabel.className = "calendar-weekday";
    weekdayLabel.textContent = weekday;
    weekdayLabel.setAttribute("aria-hidden", "true");
    streakCalendar.appendChild(weekdayLabel);
});

for (let blankDay = 0; blankDay < firstWeekday; blankDay += 1) {
    const blankCell = document.createElement("span");
    blankCell.className = "calendar-blank";
    blankCell.setAttribute("aria-hidden", "true");
    streakCalendar.appendChild(blankCell);
}

for (let day = 1; day <= daysInMonth; day += 1) {
    const dateCell = document.createElement("span");
    dateCell.className = "calendar-date";
    dateCell.textContent = String(day);
    dateCell.setAttribute("aria-label", `Tanggal ${day}, belum ada aktivitas tercatat`);

    if (day === currentDate.getDate()) {
        dateCell.classList.add("is-today");
    }

    streakCalendar.appendChild(dateCell);
}

const assistantPanel = document.getElementById("assistantPanel");
const assistantToggle = document.getElementById("spiderAssistantToggle");
const assistantClose = document.getElementById("assistantClose");
const assistantMessages = document.getElementById("assistantMessages");
const assistantMood = document.getElementById("assistantMood");
const floatingMood = document.getElementById("floatingMood");

function setAssistantOpen(isOpen) {
    assistantPanel.hidden = !isOpen;
    assistantToggle.setAttribute("aria-expanded", String(isOpen));
    assistantToggle.setAttribute(
        "aria-label",
        isOpen ? "Tutup Spider Assistant" : "Buka Spider Assistant"
    );
    assistantMood.textContent = isOpen ? "😊" : "😉";
    floatingMood.textContent = isOpen ? "✦" : "♡";

    if (isOpen) {
        assistantMessages.scrollTop = assistantMessages.scrollHeight;
    }
}

assistantToggle.addEventListener("click", () => {
    setAssistantOpen(assistantPanel.hidden);
});

assistantClose.addEventListener("click", () => {
    setAssistantOpen(false);
});

function appendChatMessage(message, className) {
    const messageElement = document.createElement("div");
    messageElement.className = `chat-message ${className}`;
    messageElement.textContent = message;
    assistantMessages.appendChild(messageElement);
    assistantMessages.scrollTop = assistantMessages.scrollHeight;
}

document.querySelectorAll(".assistant-quick-prompts button").forEach((prompt) => {
    prompt.addEventListener("click", () => {
        appendChatMessage(prompt.dataset.question, "user-message");
        appendChatMessage(prompt.dataset.answer, "assistant-message");

        if (prompt.dataset.question.includes("motivasi")) {
            assistantMood.textContent = "🥰";
        } else if (prompt.dataset.question.includes("minuman")) {
            assistantMood.textContent = "🤓";
        } else {
            assistantMood.textContent = "✨";
        }
    });
});
