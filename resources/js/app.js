import './bootstrap';

const dateFormatter = new Intl.DateTimeFormat('fr-FR', {
    weekday: 'long',
    day: '2-digit',
    month: 'long',
    year: 'numeric',
});
const timeFormatter = new Intl.DateTimeFormat('fr-FR', {
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hourCycle: 'h23',
});
const localDateTimeFormatter = new Intl.DateTimeFormat('fr-FR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
});
const browserTimeZone = Intl.DateTimeFormat().resolvedOptions().timeZone;

document.querySelectorAll('[data-open-dialog]').forEach((trigger) => {
    const dialog = document.getElementById(trigger.getAttribute('data-open-dialog'));

    if (!(dialog instanceof HTMLDialogElement)) {
        return;
    }

    trigger.addEventListener('click', () => dialog.showModal());
});

document.querySelectorAll('dialog[data-open-on-load="true"]').forEach((dialog) => {
    if (dialog instanceof HTMLDialogElement) {
        dialog.showModal();
    }
});

document.querySelectorAll('dialog').forEach((dialog) => {
    dialog.querySelectorAll('[data-close-dialog]').forEach((trigger) => {
        trigger.addEventListener('click', () => dialog.close());
    });

    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });
});

const clientDialog = document.getElementById('client-dialog');
const clientDialogContent = document.getElementById('client-dialog-content');

document.querySelectorAll('[data-client-dialog]').forEach((trigger) => {
    trigger.addEventListener('click', async () => {
        const url = trigger.getAttribute('data-client-url');

        if (!(clientDialog instanceof HTMLDialogElement) || !(clientDialogContent instanceof HTMLDivElement) || !url) {
            return;
        }

        clientDialog.showModal();
        clientDialogContent.textContent = 'Chargement de la fiche client…';

        try {
            const response = await fetch(url, {
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            });

            if (!response.ok || response.redirected) {
                throw new Error(`Chargement de la fiche client impossible (${response.status}).`);
            }

            clientDialogContent.innerHTML = await response.text();
        } catch (error) {
            const message = document.createElement('p');
            message.className = 'flash error';
            message.textContent = 'Impossible de charger cette fiche. Vérifiez votre connexion ou ouvrez-la depuis la rubrique Clients.';
            clientDialogContent.replaceChildren(message);
            console.error('Client details could not be loaded in the reservation dialog.', error);
        }
    });
});

const updateLocalClock = () => {
    const now = new Date();
    document.querySelectorAll('[data-local-date]').forEach((element) => {
        element.textContent = dateFormatter.format(now);
    });
    document.querySelectorAll('[data-local-clock]').forEach((element) => {
        element.textContent = timeFormatter.format(now);
        element.title = browserTimeZone;
    });
};

updateLocalClock();
window.setInterval(updateLocalClock, 1000);

document.querySelectorAll('[data-local-datetime]').forEach((element) => {
    const dateTime = new Date(element.getAttribute('datetime'));

    if (!Number.isNaN(dateTime.getTime())) {
        element.textContent = localDateTimeFormatter.format(dateTime);
        element.title = browserTimeZone;
    }
});

const currentLocalTime = () => {
    const parts = new Intl.DateTimeFormat('en-GB', {
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(new Date());
    const hour = parts.find((part) => part.type === 'hour')?.value;
    const minute = parts.find((part) => part.type === 'minute')?.value;

    return hour && minute ? `${hour}:${minute}` : '';
};

document.querySelectorAll('[data-client-timezone]').forEach((input) => {
    if (input instanceof HTMLInputElement && input.dataset.useBrowserZone !== 'false') {
        input.value = browserTimeZone;
    }
});

document.querySelectorAll('[data-local-check-in-time]').forEach((input) => {
    if (input instanceof HTMLInputElement && input.dataset.useLocalTime !== 'false') {
        input.value = currentLocalTime();
    }
});

document.querySelectorAll('[data-local-datetime-input]').forEach((input) => {
    if (!(input instanceof HTMLInputElement) || input.dataset.useLocalTime === 'false') {
        return;
    }

    const now = new Date();
    const pad = (value) => String(value).padStart(2, '0');
    input.value = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
});

document.querySelectorAll('[data-password-toggle]').forEach((toggle) => {
    const input = document.getElementById(toggle.getAttribute('aria-controls'));

    if (!(input instanceof HTMLInputElement)) {
        return;
    }

    toggle.addEventListener('click', () => {
        const isVisible = input.type === 'text';
        input.type = isVisible ? 'password' : 'text';
        toggle.setAttribute('aria-pressed', String(!isVisible));
        toggle.setAttribute('aria-label', isVisible ? 'Afficher le mot de passe' : 'Masquer le mot de passe');
    });
});

document.querySelectorAll('[data-copy-value]').forEach((button) => {
    button.addEventListener('click', async () => {
        const value = button.getAttribute('data-copy-value');
        const feedback = button.closest('td')?.querySelector('[data-copy-feedback]');

        if (!value || !(feedback instanceof HTMLElement)) {
            return;
        }

        try {
            await navigator.clipboard.writeText(value);
            feedback.textContent = 'Lien copié.';
        } catch (error) {
            feedback.textContent = 'Copie impossible ici. Ouvrez le lien pour le copier manuellement.';
            console.error('Payment link could not be copied.', error);
        }
    });
});
