(function () {
    'use strict';

    const installer = document.querySelector('[data-ppcart-plugin-installer]');
    const button = installer && installer.querySelector('[data-ppcart-install-selected]');
    if (!button) {
        return;
    }

    const strings = window.ppcartWelcome;
    let busy = false;
    const selections = () => Array.from(installer.querySelectorAll('input[name="ppcart_plugins[]"]'));
    const updateButton = () => {
        button.disabled = busy || !selections().some((input) => input.checked);
    };

    async function request(action, data) {
        const response = await fetch(window.ajaxurl, {
            method: 'POST',
            credentials: 'same-origin',
            body: new URLSearchParams(Object.assign({
                action,
                _ajax_nonce: window.wp.updates.ajaxNonce
            }, data))
        });
        const result = await response.json();
        if (!response.ok || !result || !result.success) {
            throw new Error(result && result.data && result.data.errorMessage || strings.failed);
        }
        return result.data;
    }

    function badge(card, text) {
        const element = document.createElement('span');
        element.className = 'ppcart-welcome__badge';
        element.textContent = text;
        card.querySelector('[data-ppcart-plugin-state]').replaceChildren(element);
    }

    function removeSelection(input) {
        const label = installer.querySelector('label[for="' + input.id + '"]');
        const heading = document.createElement('strong');
        heading.textContent = label.textContent;
        label.replaceWith(heading);
        input.remove();
    }

    installer.addEventListener('change', updateButton);
    button.addEventListener('click', async () => {
        const selected = selections().filter((input) => input.checked);
        if (busy || !selected.length) {
            return;
        }
        busy = true;
        updateButton();
        selections().forEach((input) => { input.disabled = true; });

        for (const input of selected) {
            const card = input.closest('[data-ppcart-plugin]');
            const status = card.querySelector('[data-ppcart-plugin-status]');
            status.classList.remove('ppcart-welcome__plugin-status--error');
            status.textContent = strings.installing;
            card.setAttribute('aria-busy', 'true');
            try {
                const installed = await request('install-plugin', { slug: input.value });
                const slug = input.value;
                removeSelection(input);
                badge(card, strings.installed);
                const plugin = installed.activateUrl && new URL(installed.activateUrl, window.location.href).searchParams.get('plugin');
                if (!plugin) {
                    throw new Error(strings.activateManually);
                }
                status.textContent = strings.activating;
                await request('activate-plugin', { slug, plugin, name: card.dataset.pluginName });
                badge(card, strings.active);
                status.textContent = strings.active;
            } catch (error) {
                status.classList.add('ppcart-welcome__plugin-status--error');
                status.textContent = error.message || strings.failed;
            } finally {
                card.removeAttribute('aria-busy');
            }
        }

        busy = false;
        selections().forEach((input) => { input.disabled = false; });
        updateButton();
    });
    updateButton();
}());
