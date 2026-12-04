(function () {
    'use strict';

    const installer = document.querySelector('[data-ppcart-plugin-installer]');
    if (!installer) {
        return;
    }

    const strings = window.ppcartWelcome;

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

    function pill(card, text, active) {
        const element = card.querySelector('[data-ppcart-plugin-pill]');
        element.textContent = text;
        element.classList.toggle('ppcart-welcome__pill--ok', active);
        element.classList.toggle('ppcart-welcome__pill--off', !active);
    }

    installer.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-ppcart-install]');
        if (!button || button.disabled) {
            return;
        }
        const card = button.closest('[data-ppcart-plugin]');
        const status = card.querySelector('[data-ppcart-plugin-status]');
        const slug = card.dataset.ppcartPlugin;
        button.disabled = true;
        card.setAttribute('aria-busy', 'true');
        status.classList.remove('ppcart-welcome__plugin-status--error');
        status.textContent = strings.installing;
        try {
            const installed = await request('install-plugin', { slug });
            button.remove();
            pill(card, strings.installed, false);
            const plugin = installed.activateUrl && new URL(installed.activateUrl, window.location.href).searchParams.get('plugin');
            if (!plugin) {
                throw new Error(strings.activateManually);
            }
            status.textContent = strings.activating;
            await request('activate-plugin', { slug, plugin, name: card.dataset.pluginName });
            pill(card, strings.active, true);
            status.textContent = '';
        } catch (error) {
            button.disabled = false;
            status.classList.add('ppcart-welcome__plugin-status--error');
            status.textContent = error.message || strings.failed;
        } finally {
            card.removeAttribute('aria-busy');
        }
    });
}());
