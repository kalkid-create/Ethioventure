(function () {
    "use strict";

    const LOCATIONS = [
        "Addis Ababa", "Afar", "Amhara", "Benishangul-Gumuz",
        "Central Ethiopia", "Gambela", "Harari", "Oromia", "Sidama",
        "Somali", "South Ethiopia", "Southwest Ethiopia", "Tigray",
        "Dire Dawa", "Bahir Dar", "Gondar", "Dessie", "Debre Markos",
        "Debre Tabor", "Finote Selam", "Lalibela", "Mekelle", "Adigrat",
        "Axum", "Adama", "Bishoftu", "Jimma", "Hawassa", "Shashemene",
        "Arba Minch", "Wolaita Sodo", "Dilla", "Harar", "Jigjiga",
        "Semera", "Assosa", "Nekemte", "Ambo", "Woliso", "Bonga",
        "Mizan Aman"
    ];

    function normalize(value) {
        return value.trim().toLocaleLowerCase();
    }

    function initAutocomplete(input) {
        if (!input || input.dataset.locationAutocomplete === "ready") return;

        input.dataset.locationAutocomplete = "ready";
        input.setAttribute("role", "combobox");
        input.setAttribute("aria-autocomplete", "list");
        input.setAttribute("aria-expanded", "false");

        const wrapper = input.closest(".auth-form-group") || input.parentElement;
        wrapper.classList.add("location-autocomplete");

        const list = document.createElement("ul");
        list.className = "location-suggestions";
        list.setAttribute("role", "listbox");
        list.hidden = true;
        wrapper.appendChild(list);

        let matches = [];
        let activeIndex = -1;

        function close() {
            list.hidden = true;
            input.setAttribute("aria-expanded", "false");
            input.removeAttribute("aria-activedescendant");
            activeIndex = -1;
        }

        function selectLocation(location) {
            input.value = location;
            close();
            input.dispatchEvent(new Event("input", { bubbles: true }));
            input.focus();
        }

        function setActive(index) {
            activeIndex = index;
            Array.from(list.children).forEach((item, itemIndex) => {
                item.classList.toggle("active", itemIndex === index);
                item.setAttribute("aria-selected", String(itemIndex === index));
            });
            if (index >= 0) {
                const active = list.children[index];
                input.setAttribute("aria-activedescendant", active.id);
                active.scrollIntoView({ block: "nearest" });
            } else {
                input.removeAttribute("aria-activedescendant");
            }
        }

        function render() {
            const query = normalize(input.value);
            matches = LOCATIONS.filter((location) =>
                normalize(location).includes(query)
            ).slice(0, 8);

            list.replaceChildren();
            activeIndex = -1;

            if (!query || matches.length === 0) {
                close();
                return;
            }

            matches.forEach((location, index) => {
                const item = document.createElement("li");
                item.id = `${input.id}-suggestion-${index}`;
                item.className = "location-suggestion";
                item.setAttribute("role", "option");
                item.setAttribute("aria-selected", "false");
                item.textContent = location;
                item.addEventListener("mousedown", (event) => {
                    event.preventDefault();
                    selectLocation(location);
                });
                list.appendChild(item);
            });

            list.hidden = false;
            input.setAttribute("aria-expanded", "true");
        }

        input.addEventListener("input", render);
        input.addEventListener("keydown", (event) => {
            if (list.hidden) return;

            if (event.key === "ArrowDown") {
                event.preventDefault();
                setActive(activeIndex < matches.length - 1 ? activeIndex + 1 : 0);
            } else if (event.key === "ArrowUp") {
                event.preventDefault();
                setActive(activeIndex > 0 ? activeIndex - 1 : matches.length - 1);
            } else if (event.key === "Enter" && activeIndex >= 0) {
                event.preventDefault();
                selectLocation(matches[activeIndex]);
            } else if (event.key === "Escape") {
                event.preventDefault();
                close();
            }
        });

        document.addEventListener("mousedown", (event) => {
            if (!wrapper.contains(event.target)) close();
        });

        input.setAttribute("aria-controls", list.id || `${input.id}-suggestions`);
        list.id = input.getAttribute("aria-controls");
    }

    function init() {
        ["startup-location", "investor-location"].forEach((id) => {
            initAutocomplete(document.getElementById(id));
        });
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init);
    } else {
        init();
    }
})();
