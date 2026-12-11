import { expect, test } from '@playwright/test';

import { AdminConfig } from '../support/admin-config';

const config = AdminConfig.fromEnv();

for (const control of ['integration', 'sticky', 'bottom', 'pages']) {
  test(`settings ${control} control submits its intended form`, { tag: ['@admin', '@admin-core'] }, async ({ page }) => {
    test.skip(!config.hasCredentials(), 'WordPress admin credentials are required.');
    await page.goto(`${config.host()}/wp-admin/admin.php?page=ppcart-settings#integrations`);
    await expect(page.locator('.ppcart-settings-page')).toHaveClass(/is-js-ready/);

    // Capture actual browser form submission without changing settings or creating pages.
    await page.evaluate(() => {
      document.addEventListener('submit', (event) => {
        event.preventDefault();
        const form = event.target as HTMLFormElement;
        const data = new FormData(form, (event as SubmitEvent).submitter);
        document.body.dataset.submittedForm = form.id;
        document.body.dataset.submittedAction = String(data.get('action'));
        document.body.dataset.submittedReferer = String(data.get('_wp_http_referer'));
        document.body.dataset.submittedSave = String(data.get('submit'));
      }, true);
    });

    const selectors = {
      integration: '.ppcart-settings__integration-panel [data-pp-save]',
      sticky: '.ppcart-settings__savebar [data-pp-save]',
      bottom: '.ppcart-settings__bottom-save',
      pages: 'button[form="ppcart-shopping-cart-pages-form"]',
    };
    // Hidden tabs and drawers are intentional: exercise each bound Save handler.
    await page.locator(selectors[control as keyof typeof selectors]).first().evaluate((button: HTMLButtonElement) => button.click());

    const isPages = control === 'pages';
    await expect(page.locator('body')).toHaveAttribute('data-submitted-form', isPages ? 'ppcart-shopping-cart-pages-form' : 'ppcart-settings-form');
    await expect(page.locator('body')).toHaveAttribute('data-submitted-action', isPages ? 'ppcart_shopping_cart_create_pages' : 'update');
    if (!isPages) {
      await expect(page.locator('body')).toHaveAttribute('data-submitted-referer', /#integrations$/);
      await expect(page.locator('body')).toHaveAttribute('data-submitted-save', 'Save changes');
    }
  });
}
