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
