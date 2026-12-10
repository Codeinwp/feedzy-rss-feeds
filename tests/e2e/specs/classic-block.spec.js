/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { getOrderFeedUrl } from '../utils';

const THUMBNAIL =
	'http://img.feedzy.test/thumb.png?src=http://cdn.feedzy.test/a.png';
const UPGRADED_THUMBNAIL =
	'https://img.feedzy.test/thumb.png?src=http://cdn.feedzy.test/a.png';

/**
 * @typedef {{editor: import('@wordpress/e2e-test-utils-playwright').Editor, page: import('@playwright/test').Page, admin: import('@wordpress/e2e-test-utils-playwright').Admin}} ThumbnailFixtures
 */

/**
 * Make the block's feed URL validation succeed without a network request.
 *
 * @param {import('@playwright/test').Page} page The editor page.
 * @return {Promise<void>}
 */
async function mockFeedValidation(page) {
	await page.route(/admin-ajax\.php/, (route) => {
		if (!route.request().postData()?.includes('feedzy_validate_feed')) {
			return route.fallback();
		}
		return route.fulfill({
			status: 200,
			contentType: 'application/json',
			body: JSON.stringify({
				success: true,
				data: { results: [{ status: 'success', message: 'OK' }] },
			}),
		});
	});
}

/**
 * Insert a classic block whose mocked feed has one http thumbnail.
 *
 * @param {ThumbnailFixtures} fixtures  Test fixtures.
 * @param {boolean}           httpLoads Whether the http image request succeeds; https requests always fail.
 * @return {Promise<{image: import('@playwright/test').Locator, requested: string[]}>} The editor thumbnail and the image URLs requested so far.
 */
async function loadThumbnailFeed({ editor, page, admin }, httpLoads) {
	const requested = [];

	await mockFeedValidation(page);
	await page.route(/feedzy(\/|%2F)v1(\/|%2F)feed/, (route) =>
		route.fulfill({
			status: 200,
			contentType: 'application/json',
			body: JSON.stringify({
				channel: null,
				items: [
					{
						title: 'Image item',
						link: 'https://example.com/item',
						creator: null,
						source: '',
						pubDate: 1700000000,
						date: 'November 14, 2023',
						time: '10:13 pm',
						description: 'Description',
						thumbnail: THUMBNAIL,
						default_img: '',
						price: null,
						media: null,
						categories: null,
					},
				],
			}),
		})
	);
	await page.route(/img\.feedzy\.test/, (route) => {
		const url = route.request().url();
		requested.push(url);
		if (url.startsWith('https:') || !httpLoads) {
			return route.abort('failed');
		}
		return route.fulfill({
			status: 200,
			contentType: 'image/png',
			body: Buffer.from(
				'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=',
				'base64'
			),
		});
	});

	await admin.createNewPost();
	await editor.insertBlock({
		name: 'feedzy-rss-feeds/feedzy-block',
		attributes: {
			feeds: 'https://example.com/feed/',
			max: 1,
		},
	});

	return {
		image: editor.canvas.locator('.feedzy-rss .rss_image img'),
		requested,
	};
}

test.describe('Feedzy Classic Block', () => {
	test('check validation for invalid URL', async ({
		editor,
		page,
		admin,
	}) => {
		await admin.createNewPost();

		await editor.insertBlock({
			name: 'feedzy-rss-feeds/feedzy-block',
		});

		await editor.canvas
			.getByPlaceholder('Enter URL or group of your')
			.fill('http://invalid-url.com/feed');

		await editor.canvas.getByRole('button', { name: 'Load Feed' }).click();

		await editor.canvas
			.locator('.feedzy-validation-results')
			.waitFor({ timeout: 30000 });

		await expect(
			editor.canvas
				.locator('.feedzy-validation-results .is-error')
				.getByText('http://invalid-url.com/feed', { exact: true })
		).toBeVisible();
	});

	test('check validation for invalid and valid URL', async ({
		editor,
		page,
		admin,
	}) => {
		await admin.createNewPost();

		await editor.insertBlock({
			name: 'feedzy-rss-feeds/feedzy-block',
		});

		await editor.canvas
			.getByPlaceholder('Enter URL or group of your')
			.fill(
				'http://invalid-url.com/feed, https://www.nasa.gov/feeds/iotd-feed/'
			);

		await editor.canvas.getByRole('button', { name: 'Load Feed' }).click();

		await editor.canvas
			.locator('.feedzy-validation-results')
			.waitFor({ timeout: 30000 });

		await expect(
			editor.canvas
				.locator('.feedzy-validation-results .is-error')
				.getByText('http://invalid-url.com/feed', { exact: true })
		).toBeVisible();

		await expect(
			editor.canvas
				.locator('.feedzy-validation-results .is-success')
				.getByText('https://www.nasa.gov/feeds/iotd-feed/', {
					exact: true,
				})
		).toBeVisible();
	});

	test('check aspect ratio default', async ({ editor, page, admin }) => {
		await admin.createNewPost();

		await editor.insertBlock({
			name: 'feedzy-rss-feeds/feedzy-block',
			attributes: {
				feeds: 'https://www.nasa.gov/feeds/iotd-feed/',
				max: 1,
			},
		});

		const postId = await editor.publishPost();
		await page.goto(`/?p=${postId}`);

		const image = page.locator('.feedzy-rss .rss_image img');
		await expect(image).toHaveAttribute(
			'style',
			'height:150px;width:150px'
		);
	});

	test('check aspect ratio (3/2)', async ({ editor, page, admin }) => {
		await admin.createNewPost();

		await editor.insertBlock({
			name: 'feedzy-rss-feeds/feedzy-block',
			attributes: {
				aspectRatio: '3/2',
				feeds: 'https://www.nasa.gov/feeds/iotd-feed/',
				max: 1,
			},
		});

		const postId = await editor.publishPost();
		await page.goto(`/?p=${postId}`);

		const image = page.locator('.feedzy-rss .rss_image img');
		await expect(image).toHaveAttribute('style', /aspect-ratio:\s*3\/2;/i);
	});

	test('check aspect ratio auto', async ({ editor, page, admin }) => {
		await admin.createNewPost();

		await editor.insertBlock({
			name: 'feedzy-rss-feeds/feedzy-block',
			attributes: {
				aspectRatio: 'auto',
				feeds: 'https://www.nasa.gov/feeds/iotd-feed/',
				max: 1,
			},
		});

		const postId = await editor.publishPost();
		await page.goto(`/?p=${postId}`);

		const image = page.locator('.feedzy-rss .rss_image img');
		await expect(image).toHaveAttribute('style', /aspect-ratio:\s*auto;/i);
	});

	test('embed youtube video', async ({ editor, page, admin }) => {
		await admin.createNewPost();

		await editor.insertBlock({
			name: 'feedzy-rss-feeds/feedzy-block',
			attributes: {
				feeds: 'https://www.youtube.com/feeds/videos.xml?channel_id=UCSHmNs-_UuU1CfPhSbilTZQ',
				max: 1,
			},
		});

		const postId = await editor.publishPost();
		await page.goto(`/?p=${postId}`);

		const rssContainer = page.locator('.rss_item').first();
		await expect(rssContainer).toBeVisible();

		const youtubeLink = rssContainer
			.locator('a[href*="youtube.com/"]')
			.first();
		await expect(youtubeLink).toBeVisible();

		const image = rssContainer.locator('img').first();
		await expect(image).toBeVisible();
	});

	test('create feedzy group with multiple URLs and load in classic block', async ({
		editor,
		page,
		admin,
	}) => {
		const FEED_URL_1 = 'https://themeisle.com/blog/feed/';
		const FEED_URL_2 = 'https://s3.amazonaws.com/verti-utils/sample-feed-import.xml';
		const GROUP_NAME = `Multi URL Group ${Math.floor(Math.random() * 10000)}`;
		const POST_TITLE = `Feedzy Classic Multi URL Test ${Math.floor(Math.random() * 10000)}`;

		await page.goto('/wp-admin/post-new.php?post_type=feedzy_categories');
		await page.locator('#title').click();
		await page.keyboard.type(GROUP_NAME);

		await page.locator('textarea[name="feedzy_category_feed"]').click();
		await page.keyboard.type(`${FEED_URL_1}, ${FEED_URL_2}`);
		
		await Promise.all([
			page.waitForURL(/post\.php\?post=\d+&action=edit/),
			page.getByRole('button', { name: 'Publish', exact: true }).click(),
		]);

		await page.goto('/wp-admin/post-new.php');

		if (
			(await page.$(
				'.edit-post-welcome-guide .components-modal__header button'
			)) !== null
		) {
			await page.click(
				'.edit-post-welcome-guide .components-modal__header button'
			);
		}

		await editor.canvas.getByLabel('Add title').click();
		await page.keyboard.type(POST_TITLE);

		await editor.insertBlock({ name: 'feedzy-rss-feeds/feedzy-block' });

		await editor.canvas
			.getByPlaceholder('Enter URL or group of your')
			.click();
		await page.keyboard.type(GROUP_NAME);
		await page.waitForTimeout(500);

		const loadFeedButton = editor.canvas.getByRole('button', {
			name: 'Load Feed',
			exact: true,
		});
		const isDisabled = await loadFeedButton.isDisabled();
		expect(isDisabled).toBe(false);
		await loadFeedButton.click();
		await page.waitForTimeout(2000);

		const postId = await editor.publishPost();

		await page.goto(`/?p=${postId}`);
		await page.waitForTimeout(2000);

		const feedzyBlock = await page.$('.feedzy-rss');
		expect(feedzyBlock).not.toBeNull();

		const rssItems = await page.$$('.feedzy-rss .rss_item');
		expect(rssItems.length).toBeGreaterThan(0);

		const firstItem = page.locator('.feedzy-rss .rss_item').first();
		await expect(firstItem).toBeVisible();
	});

	test('editor thumbnail falls back to http when https fails', async ({
		editor,
		page,
		admin,
	}) => {
		const { image, requested } = await loadThumbnailFeed(
			{ editor, page, admin },
			true
		);

		await expect(image).toHaveAttribute('src', THUMBNAIL);
		await expect
			.poll(() => image.evaluate((img) => img.naturalWidth))
			.toBe(1);
		expect(requested).toEqual([UPGRADED_THUMBNAIL, THUMBNAIL]);
	});

	test('editor thumbnail retries only once when every load fails', async ({
		editor,
		page,
		admin,
	}) => {
		const { image, requested } = await loadThumbnailFeed(
			{ editor, page, admin },
			false
		);

		await expect(image).toHaveAttribute('src', THUMBNAIL);
		await expect.poll(() => requested.length).toBe(2);
		await page.waitForTimeout(1000);
		expect(requested).toEqual([UPGRADED_THUMBNAIL, THUMBNAIL]);
	});

	test('feed markup is shown as text without loading or running it (pro#1061)', async ({
		editor,
		page,
		admin,
	}) => {
		const injected =
			'<img src="https://xss.feedzy.test/x.png" onerror="window.feedzyXss = true">';
		const requested = [];

		await mockFeedValidation(page);
		await page.route(/xss\.feedzy\.test/, (route) => {
			requested.push(route.request().url());
			return route.abort('failed');
		});
		await page.route(/feedzy(\/|%2F)v1(\/|%2F)feed/, (route) =>
			route.fulfill({
				status: 200,
				contentType: 'application/json',
				body: JSON.stringify({
					channel: {
						title: `${injected}Channel &amp; title`,
						description: injected,
						permalink: null,
					},
					items: [
						{
							title: `${injected}Item &amp; title`,
							link: 'https://example.com/item',
							creator: null,
							source: '',
							pubDate: 1700000000,
							date: `${injected}November 14, 2023`,
							time: '10:13 pm',
							description: `${injected}Safe &amp; sound`,
							thumbnail: '',
							default_img: '',
							price: null,
							media: null,
							categories: injected,
						},
					],
				}),
			})
		);

		await admin.createNewPost();
		await editor.insertBlock({
			name: 'feedzy-rss-feeds/feedzy-block',
			attributes: {
				feeds: 'https://example.com/feed/',
				max: 1,
				thumb: 'no',
			},
		});

		const feed = editor.canvas.locator('.feedzy-rss');
		await expect(feed.locator('.rss_title')).toHaveText('Channel & title');
		await expect(feed.locator('.title')).toHaveText('Item & title');
		await expect(feed.locator('.description')).toHaveText('Safe & sound');

		await page.waitForTimeout(1000);
		expect(requested).toEqual([]);
		expect(await page.evaluate(() => window.feedzyXss)).toBeUndefined();
	});

	test('placeholder shows its icons and aligns the feed input with Load Feed', async ({
		editor,
		admin,
		requestUtils,
	}) => {
		// The dropdown arrow only renders once a feed group exists.
		const group = await requestUtils.rest({
			path: '/wp/v2/feedzy_categories',
			method: 'POST',
			data: { title: 'Placeholder Icons Group', status: 'publish' },
		});

		try {
			await admin.createNewPost();
			await editor.insertBlock({
				name: 'feedzy-rss-feeds/feedzy-block',
			});

			const block = editor.canvas.locator(
				'.wp-block-feedzy-rss-feeds-feedzy-block'
			);
			await expect(block.locator('.dashicons-rss')).toBeVisible();
			await expect(
				block.locator('.feedzy-source + .dashicons-arrow-down-alt2')
			).toBeVisible();

			const input = await block
				.locator('.feedzy-source input')
				.boundingBox();
			const button = await block
				.getByRole('button', { name: 'Load Feed' })
				.boundingBox();
			expect(input.height).toBe(button.height);
			expect(input.y + input.height / 2).toBe(
				button.y + button.height / 2
			);
		} finally {
			await requestUtils.rest({
				path: `/wp/v2/feedzy_categories/${group.id}`,
				method: 'DELETE',
				params: { force: true },
			});
		}
	});

	test('saved feed group loads its feed when the post is reopened', async ({
		editor,
		page,
		admin,
		requestUtils,
	}) => {
		const GROUP_NAME = `Reopen Group ${Math.floor(Math.random() * 10000)}`;

		await page.goto('/wp-admin/post-new.php?post_type=feedzy_categories');
		await page.locator('#title').fill(GROUP_NAME);
		await page
			.locator('textarea[name="feedzy_category_feed"]')
			.fill(getOrderFeedUrl(page, 'reopen-group'));
		await page
			.getByRole('button', { name: 'Publish', exact: true })
			.click();
		await page.waitForURL(/post\.php\?post=\d+/);
		const groupId = new URL(page.url()).searchParams.get('post');

		try {
			await admin.createNewPost();
			await editor.insertBlock({
				name: 'feedzy-rss-feeds/feedzy-block',
			});
			await editor.canvas
				.getByPlaceholder('Enter URL or group of your')
				.fill(GROUP_NAME);
			await editor.canvas
				.getByRole('button', { name: 'Load Feed' })
				.click();
			await expect(editor.canvas.locator('.feedzy-rss')).toBeVisible();

			const postId = await editor.publishPost();
			await admin.editPost(postId);

			await expect(editor.canvas.locator('.feedzy-rss')).toBeVisible();
			await expect(
				editor.canvas.locator('.feedzy-validation-results')
			).toHaveCount(0);
		} finally {
			await requestUtils.rest({
				path: `/wp/v2/feedzy_categories/${groupId}`,
				method: 'DELETE',
				params: { force: true },
			});
		}
	});
});
