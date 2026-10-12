import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.start();

// Theme toggle. The <html> class is already set by the inline head script;
// this only handles clicks and keeps the accessible label in step with the
// action the button will perform.
document.addEventListener('DOMContentLoaded', () => {
    const buttons = document.querySelectorAll('[data-theme-toggle]');

    if (buttons.length === 0) {
        return;
    }

    const syncLabels = () => {
        const isDark = document.documentElement.classList.contains('dark');

        buttons.forEach((button) => {
            const label = isDark
                ? button.dataset.labelLight
                : button.dataset.labelDark;

            button.setAttribute('aria-label', label);
            button.setAttribute('title', label);
        });
    };

    syncLabels();

    buttons.forEach((button) => {
        button.addEventListener('click', () => {
            const isDark = document.documentElement.classList.toggle('dark');

            try {
                localStorage.setItem('theme', isDark ? 'dark' : 'light');
            } catch (e) {
                // Storage unavailable: the choice just will not persist.
            }

            syncLabels();
        });
    });
});

// Overdue follow-ups: mark one done from the header bell without navigating.
// Both bells (desktop header and mobile bar) render the same rows, so a
// completion updates every copy.
document.addEventListener('DOMContentLoaded', () => {
    const refresh = () => {
        const lists = document.querySelectorAll('[data-overdue-list]');
        const remaining = lists.length
            ? lists[0].querySelectorAll('[data-overdue-row]').length
            : 0;

        lists.forEach((list) => {
            if (list.querySelector('[data-overdue-row]') || list.querySelector('[data-overdue-empty]')) {
                return;
            }

            const template = document.querySelector('[data-overdue-empty-template]');

            if (template) {
                list.appendChild(template.content.cloneNode(true));
            }
        });

        document.querySelectorAll('[data-overdue-badge]').forEach((badge) => {
            if (remaining === 0) {
                badge.remove();
                return;
            }

            badge.textContent = remaining > 9 ? '9+' : String(remaining);
        });
    };

    document.querySelectorAll('[data-complete-activity]').forEach((button) => {
        button.addEventListener('click', async () => {
            const url = button.dataset.completeActivity;
            const token = document.querySelector('meta[name="csrf-token"]')?.content;

            button.disabled = true;

            try {
                const response = await fetch(url, {
                    method: 'PATCH',
                    headers: {
                        'X-CSRF-TOKEN': token ?? '',
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                if (! response.ok) {
                    throw new Error(response.status);
                }

                // Drop this activity from every bell that lists it.
                document.querySelectorAll(`[data-complete-activity="${url}"]`).forEach((match) => {
                    match.closest('[data-overdue-row]')?.remove();
                });

                refresh();
            } catch (e) {
                // Leave the row in place so the state stays truthful.
                button.disabled = false;
            }
        });
    });
});

// Global search. The server renders the grouped results partial; this only
// fetches it, shows it, and handles the keyboard. There is one box in the
// desktop header and one in the mobile panel, so every instance is wired.
document.addEventListener('DOMContentLoaded', () => {
    const roots = [...document.querySelectorAll('[data-search]')];

    if (roots.length === 0) {
        return;
    }

    const minLength = 2;
    const debounceMs = 250;

    roots.forEach((root) => {
        const input = root.querySelector('[data-search-input]');
        const panel = root.querySelector('[data-search-results]');

        let timer = null;
        let controller = null;
        let active = -1;

        const options = () => [...panel.querySelectorAll('[data-search-result]')];

        const highlight = (index) => {
            const items = options();

            items.forEach((item, i) => {
                const on = i === index;
                item.dataset.active = on ? 'true' : 'false';
                item.setAttribute('aria-selected', on ? 'true' : 'false');
            });

            active = index;

            if (index >= 0 && items[index]) {
                items[index].scrollIntoView({ block: 'nearest' });
            }
        };

        const open = () => {
            panel.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        };

        const close = () => {
            panel.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            highlight(-1);
        };

        const search = async (term) => {
            // Abandon a slower earlier request so results cannot arrive out of order.
            controller?.abort();
            controller = new AbortController();

            try {
                const response = await fetch(`${input.dataset.searchUrl}?q=${encodeURIComponent(term)}`, {
                    headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: controller.signal,
                });

                if (! response.ok) {
                    throw new Error(response.status);
                }

                panel.innerHTML = await response.text();
                highlight(-1);
                open();
            } catch (e) {
                if (e.name !== 'AbortError') {
                    close();
                }
            }
        };

        input.addEventListener('input', () => {
            const term = input.value.trim();

            clearTimeout(timer);

            if (term.length < minLength) {
                close();
                return;
            }

            timer = setTimeout(() => search(term), debounceMs);
        });

        input.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                close();
                return;
            }

            if (panel.hidden) {
                return;
            }

            const items = options();

            if (event.key === 'ArrowDown') {
                event.preventDefault();
                highlight(items.length ? (active + 1) % items.length : -1);
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                highlight(items.length ? (active <= 0 ? items.length - 1 : active - 1) : -1);
            } else if (event.key === 'Enter' && active >= 0 && items[active]) {
                event.preventDefault();
                window.location.href = items[active].href;
            }
        });

        document.addEventListener('click', (event) => {
            if (! root.contains(event.target)) {
                close();
            }
        });
    });

    // "/" focuses whichever box is on screen, unless the user is already typing.
    document.addEventListener('keydown', (event) => {
        if (event.key !== '/' || event.metaKey || event.ctrlKey || event.altKey) {
            return;
        }

        const el = event.target;
        const typing = el instanceof HTMLInputElement
            || el instanceof HTMLTextAreaElement
            || el instanceof HTMLSelectElement
            || (el instanceof HTMLElement && el.isContentEditable);

        if (typing) {
            return;
        }

        // offsetParent is null for the hidden breakpoint's box.
        const input = roots
            .map((root) => root.querySelector('[data-search-input]'))
            .find((candidate) => candidate.offsetParent !== null);

        if (! input) {
            // Between md and xl the header's box is folded behind a button;
            // opening it moves focus into the field.
            const toggle = [...document.querySelectorAll('[data-search-toggle]')]
                .find((candidate) => candidate.offsetParent !== null);

            if (toggle) {
                event.preventDefault();
                toggle.click();
            }

            return;
        }

        event.preventDefault();
        input.focus();
        input.select();
    });
});
