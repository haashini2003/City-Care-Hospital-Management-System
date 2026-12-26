
(function () {
    "use strict";

    const STORAGE_KEY = "citycare_theme";

    function getSavedTheme() {
        try {
            return localStorage.getItem(STORAGE_KEY) || "light";
        } catch (error) {
            return "light";
        }
    }

    function applyTheme(theme) {
        const selectedTheme = theme === "dark" ? "dark" : "light";

        document.documentElement.setAttribute("data-theme", selectedTheme);

        if (document.body) {
            document.body.classList.toggle("dark", selectedTheme === "dark");
        }

        const button = document.getElementById("themeToggle");

        if (button) {
            button.textContent = selectedTheme === "dark" ? "☀️" : "🌙";

            button.setAttribute(
                "aria-label",
                selectedTheme === "dark"
                    ? "Switch to light mode"
                    : "Switch to dark mode"
            );

            button.setAttribute(
                "title",
                selectedTheme === "dark"
                    ? "Switch to light mode"
                    : "Switch to dark mode"
            );
        }

        try {
            localStorage.setItem(STORAGE_KEY, selectedTheme);
        } catch (error) {
            console.warn("Theme preference could not be saved.");
        }
    }

    window.toggleTheme = function () {
        const currentTheme =
            document.documentElement.getAttribute("data-theme") || "light";

        applyTheme(currentTheme === "dark" ? "light" : "dark");
    };

    function initializeTheme() {
        applyTheme(getSavedTheme());
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", initializeTheme);
    } else {
        initializeTheme();
    }
})();
