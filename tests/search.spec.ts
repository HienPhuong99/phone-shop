import { test, expect } from '@playwright/test';

test.describe('Gợi ý tìm kiếm', () => {
    test.use({ viewport: { width: 1280, height: 900 } });

    test('bấm chuột vào gợi ý sản phẩm mở đúng trang', async ({ page }) => {
        await page.goto('/san-pham');
        const input = page.locator('input[name="q"]').first();
        await input.click();
        await input.fill('iphone');

        const option = page.locator('#search-suggestions [role="option"]').first();
        await expect(option).toBeVisible();
        const href = await option.getAttribute('href');
        await option.click({ delay: 100 }); // a real press, long enough for the dropdown to react

        await expect(page).toHaveURL(href!);
    });

    test('bấm chuột vào dòng máy mở danh sách của dòng đó', async ({ page }) => {
        await page.goto('/san-pham');
        await page.locator('input[name="q"]').first().click();

        const chip = page.locator('#search-suggestions a').first();
        await expect(chip).toBeVisible();
        await chip.click({ delay: 100 });

        await expect(page).toHaveURL(/\/san-pham\?series=/);
    });
});
