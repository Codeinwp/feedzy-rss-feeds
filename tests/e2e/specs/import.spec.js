/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import {
	tryCloseTourModal,
	deleteAllFeedImports,
	addFeeds,
	runFeedImport,
	addFeaturedImage,
	addContentMapping,
	getEmptyChainedActions,
	serializeChainedActions,
	wrapSerializedChainedActions,
	setItemLimit,
	getPostsByFeedzy,
	setFeedOrder,
	getOrderFeedUrl,
	createSampleImport,
	runImportByName,
} from '../utils';

test.describe('Feed Import', () => {
	const FEED_URL =
		'https://s3.amazonaws.com/verti-utils/sample-feed-import.xml';

	test.beforeEach(async ({ requestUtils }) => {
		await deleteAllFeedImports(requestUtils);
		await requestUtils.deleteAllPosts();
		await requestUtils.deleteAllMedia();
	});

	test('import feeds with shortcode', async ({ editor, page, admin }) => {
		const shortcode =
			"[feedzy-rss feeds='https://s3.amazonaws.com/verti-utils/sample-feed.xml' max='11' offset='1' feed_title='yes' refresh='1_hours' meta='yes' multiple_meta='yes' summary='yes' price='yes' mapping='price=im:price' thumb='yes' keywords_title='God, Mendes, Cyrus, Taylor' keywords_ban='Cyrus' template='style1']";

		await admin.createNewPost();

		// Insert a shortcode block.
		await editor.insertBlock({ name: 'core/shortcode' });
		await editor.canvas.getByPlaceholder('Write shortcode here…').fill(shortcode);

		const postId = await editor.publishPost();
		await page.goto(`/?p=${postId}`);

		// We should have some content.
		await expect(
			page.locator('.feedzy-rss').count()
		).resolves.toBeGreaterThan(0);
		await expect(
			page.locator('.feedzy-rss .rss_item').count()
		).resolves.toBeGreaterThan(0);
		await expect(
			page.locator('.feedzy-rss .rss_image').count()
		).resolves.toBeGreaterThan(0);
		await expect(
			page.locator('.feedzy-rss .rss_content').count()
		).resolves.toBeGreaterThan(0);
	});

	test('import lazy loading feeds with shortcode', async ({
		editor,
		page,
		admin,
	}) => {
		const lazyShortcode =
			"[feedzy-rss feeds='https://s3.amazonaws.com/verti-utils/sample-feed.xml' max='2' offset='1' feed_title='yes' refresh='1_hours' meta='yes' multiple_meta='yes' summary='yes' price='yes' mapping='price=im:price' thumb='yes' keywords_title='God, Mendes, Cyrus, Taylor' keywords_ban='Cyrus' template='style1' lazy='yes']";

		await admin.createNewPost();

		// Insert a shortcode block.
		await editor.insertBlock({ name: 'core/shortcode' });
		await editor.canvas
			.getByPlaceholder('Write shortcode here…')
			.fill(lazyShortcode);

		const postId = await editor.publishPost();
		await page.goto(`/?p=${postId}`);

		await expect(page.locator('.feedzy-lazy')).toBeVisible();

		await page.waitForSelector('.rss_title', { timeout: 5000 });

		// We should have some content after lazy loading.
		await expect(
			page.locator('.feedzy-rss .rss_item').count()
		).resolves.toBeGreaterThan(0);
		await expect(
			page.locator('.feedzy-rss .rss_image').count()
		).resolves.toBeGreaterThan(0);
		await expect(
			page.locator('.feedzy-rss .rss_content').count()
		).resolves.toBeGreaterThan(0);
	});

	// Publish a post with a lazy shortcode. A unique max value gives a cold
	// lazy-load cache so the initial render shows the loading indicator.
	async function publishLazyPost(admin, editor, max) {
		await admin.createNewPost();
		await editor.insertBlock({ name: 'core/shortcode' });
		await editor.canvas
			.getByPlaceholder('Write shortcode here…')
			.fill(
				`[feedzy-rss feeds='https://s3.amazonaws.com/verti-utils/sample-feed.xml' max='${max}' feed_title='yes' refresh='1_hours' template='style1' lazy='yes']`
			);
		return editor.publishPost();
	}

	// The request promise is created before navigation so a request fired
	// during a slow page load cannot slip past the listener.
	async function expectLazyResult(page, postId, expectedText) {
		const lazyRequest = page.waitForRequest(/feedzy\/v\d+\/lazy/);
		await page.goto(`/?p=${postId}`);
		await lazyRequest;
		await expect(page.locator('.feedzy-lazy')).toContainText(
			expectedText,
			{ timeout: 10000 }
		);
	}

	test('lazy loading feed exits loading state when the request fails', async ({
		editor,
		page,
		admin,
	}) => {
		const postId = await publishLazyPost(admin, editor, 3);

		// Force the lazy REST request to fail at the network layer.
		await page.route(/feedzy\/v\d+\/lazy/, (route) =>
			route.abort('failed')
		);

		await expectLazyResult(page, postId, 'An error occurred while fetching the feed.');
	});

	test('lazy loading feed exits loading state on a malformed response', async ({
		editor,
		page,
		admin,
	}) => {
		const postId = await publishLazyPost(admin, editor, 4);

		// The REST callback can return a raw string (e.g. a fetch error)
		// instead of the expected { success, data } envelope.
		await page.route(/feedzy\/v\d+\/lazy/, (route) =>
			route.fulfill({
				status: 200,
				contentType: 'application/json',
				body: JSON.stringify('Feed fetch failed.'),
			})
		);

		await expectLazyResult(page, postId, 'Feed fetch failed.');
	});

	test('lazy loading feed shows an error on a server error response', async ({
		editor,
		page,
		admin,
	}) => {
		const postId = await publishLazyPost(admin, editor, 5);

		await page.route(/feedzy\/v\d+\/lazy/, (route) =>
			route.fulfill({
				status: 500,
				contentType: 'application/json',
				body: JSON.stringify({
					code: 'internal_server_error',
					message: 'Internal server error',
					data: { status: 500 },
				}),
			})
		);

		await expectLazyResult(page, postId, 'An error occurred while fetching the feed.');
	});

	test('lazy loading feed shows an error when the JSON response is corrupted', async ({
		editor,
		page,
		admin,
	}) => {
		const postId = await publishLazyPost(admin, editor, 6);

		// A PHP notice printed before the JSON payload breaks parsing.
		await page.route(/feedzy\/v\d+\/lazy/, (route) =>
			route.fulfill({
				status: 200,
				contentType: 'application/json',
				body: '<b>Notice</b>: Undefined variable {"success":true,"data":{"content":"x"}}',
			})
		);

		await expectLazyResult(page, postId, 'An error occurred while fetching the feed.');
	});

	test('lazy loading feed shows the server message on a json_error response', async ({
		editor,
		page,
		admin,
	}) => {
		const postId = await publishLazyPost(admin, editor, 7);

		// The shape produced by wp_send_json_error(), e.g. a failed nonce.
		await page.route(/feedzy\/v\d+\/lazy/, (route) =>
			route.fulfill({
				status: 200,
				contentType: 'application/json',
				body: JSON.stringify({
					success: false,
					data: { message: 'Security check failed.' },
				}),
			})
		);

		await expectLazyResult(page, postId, 'Security check failed.');
	});

	test('lazy loading feed shows a markup message as text', async ({
		editor,
		page,
		admin,
	}) => {
		const postId = await publishLazyPost(admin, editor, 9);
		const message = '<img src=x onerror=alert(1)>';

		await page.route(/feedzy\/v\d+\/lazy/, (route) =>
			route.fulfill({
				status: 200,
				contentType: 'application/json',
				body: JSON.stringify({ success: false, data: { message } }),
			})
		);

		await expectLazyResult(page, postId, message);
		await expect(page.locator('.feedzy-lazy img')).toHaveCount(0);
	});

	test('lazy loading feed shows an error when a successful response has no content', async ({
		editor,
		page,
		admin,
	}) => {
		const postId = await publishLazyPost(admin, editor, 8);

		await page.route(/feedzy\/v\d+\/lazy/, (route) =>
			route.fulfill({
				status: 200,
				contentType: 'application/json',
				body: JSON.stringify({ success: true, data: {} }),
			})
		);

		await expectLazyResult(page, postId, 'An error occurred while fetching the feed.');
	});

	test('import multiple feeds with shortcode', async ({
		editor,
		page,
		admin,
	}) => {
		const multipleFeedsShortCode =
			"[feedzy-rss feeds='https://s3.amazonaws.com/verti-utils/sample-feed-multiple1.xml, https://s3.amazonaws.com/verti-utils/sample-feed-multiple2.xml' max='1' feed_title='no' refresh='1_hours' meta='yes' multiple_meta='yes' summary='yes' thumb='yes' template='style1']";

		await admin.createNewPost();

		// Insert a shortcode block.
		await editor.insertBlock({ name: 'core/shortcode' });
		await editor.canvas
			.getByPlaceholder('Write shortcode here…')
			.fill(multipleFeedsShortCode);

		const postId = await editor.publishPost();
		await page.goto(`/?p=${postId}`);

		await expect(
			page.locator('.feedzy-rss').count()
		).resolves.toBeGreaterThan(0);
		await expect(
			page.locator('.feedzy-rss .rss_item').count()
		).resolves.toBeGreaterThan(0);
		await expect(
			page.locator('.feedzy-rss .rss_image').count()
		).resolves.toBeGreaterThan(0);
		await expect(
			page.locator('.feedzy-rss .rss_content').count()
		).resolves.toBeGreaterThan(0);
	});

	test('import feeds with Gutenberg block', async ({
		editor,
		page,
		admin,
	}) => {
		await admin.createNewPost();

		// Insert a Feedzy block.
		await editor.insertBlock({ name: 'feedzy-rss-feeds/feedzy-block' });
		await editor.canvas
			.getByPlaceholder('Enter URL or group of your')
			.fill(FEED_URL);
		await editor.canvas.getByRole('button', { name: 'Load Feed' }).click();

		await editor.canvas.locator('.rss_header').waitFor();

		// We should have some preview content.
		await expect(
			editor.canvas.locator('.feedzy-rss').count()
		).resolves.toBeGreaterThan(0);
		await expect(
			editor.canvas.locator('.feedzy-rss .rss_item').count()
		).resolves.toBeGreaterThan(0);
		await expect(
			editor.canvas.locator('.feedzy-rss .rss_image').count()
		).resolves.toBeGreaterThan(0);
		await expect(
			editor.canvas.locator('.feedzy-rss .rss_content').count()
		).resolves.toBeGreaterThan(0);

		const postId = await editor.publishPost();
		await page.goto(`/?p=${postId}`);

		await expect(
			page.locator('.feedzy-rss').count()
		).resolves.toBeGreaterThan(0);
		await expect(
			page.locator('.feedzy-rss .rss_item').count()
		).resolves.toBeGreaterThan(0);
		await expect(
			page.locator('.feedzy-rss .rss_image').count()
		).resolves.toBeGreaterThan(0);
		await expect(
			page.locator('.feedzy-rss .rss_content').count()
		).resolves.toBeGreaterThan(0);
	});

	/**
	 * Create an import from the mocked order feed and return the titles it
	 * created, in the order they were imported.
	 *
	 * @param {import('playwright').Page} page         The page object.
	 * @param {Object}                    requestUtils The request utils.
	 * @param {string}                    orderLabel   The Feed Order label to select.
	 * @param {string}                    variant      A unique feed url variant.
	 * @return {Promise<string[]>} The imported post titles, oldest post first.
	 */
	const importWithFeedOrder = async (
		page,
		requestUtils,
		orderLabel,
		variant
	) => {
		await page.goto('/wp-admin/post-new.php?post_type=feedzy_imports');
		await tryCloseTourModal(page);

		await page
			.getByPlaceholder('Add a name for your import')
			.fill(`Test Title: feed order ${orderLabel}`);
		await addFeeds(page, [getOrderFeedUrl(page, variant)]);
		await setFeedOrder(page, orderLabel);

		await page
			.getByRole('button', { name: 'Save & Activate importing' })
			.click({ force: true });

		await runFeedImport(page);

		// Ordering by id gives the sequence the items were imported in.
		const posts = await getPostsByFeedzy(requestUtils, {
			orderby: 'id',
			order: 'asc',
		});

		return posts.map((post) => post.title.rendered);
	};

	// The mocked feed lists its items out of chronological order on purpose, so
	// neither expectation below can be satisfied by the original feed order.
	test('Feed Order "Latest items first" imports newest to oldest', async ({
		page,
		requestUtils,
	}) => {
		const titles = await importWithFeedOrder(
			page,
			requestUtils,
			'Latest items first',
			'desc'
		);

		expect(titles).toEqual([
			'Feedzy order newest',
			'Feedzy order second',
			'Feedzy order middle',
			'Feedzy order fourth',
			'Feedzy order oldest',
		]);
	});

	test('Feed Order "Oldest items first" imports oldest to newest', async ({
		page,
		requestUtils,
	}) => {
		const titles = await importWithFeedOrder(
			page,
			requestUtils,
			'Oldest items first',
			'asc'
		);

		expect(titles).toEqual([
			'Feedzy order oldest',
			'Feedzy order fourth',
			'Feedzy order middle',
			'Feedzy order second',
			'Feedzy order newest',
		]);
	});

	test('importing feed from URL', async ({ editor, page }) => {
		const importName = 'Test Title: importing feed from URL';

		await page.goto('/wp-admin/post-new.php?post_type=feedzy_imports');
		await tryCloseTourModal(page);

		await page
			.getByPlaceholder('Add a name for your import')
			.fill(importName);
		await addFeeds(page, [FEED_URL]);
		await page
			.getByRole('button', { name: 'Save & Activate importing' })
			.click({ force: true });

		await runFeedImport(page);
	});

	test('feed validation renders response values as text', async ({
		page,
	}) => {
		const responseUrl = '<b>https://example.com/feed</b>';
		const responseMessage = '<b>Example feed</b> 1 item found';

		await page.route(/admin-ajax\.php/, (route) => {
			if (!route.request().postData()?.includes('feedzy_validate_feed')) {
				return route.fallback();
			}

			return route.fulfill({
				status: 200,
				contentType: 'application/json',
				body: JSON.stringify({
					success: true,
					data: {
						results: [
							{
								url: responseUrl,
								status: 'success',
								message: responseMessage,
							},
						],
					},
				}),
			});
		});

		await page.goto('/wp-admin/post-new.php?post_type=feedzy_imports');
		await tryCloseTourModal(page);

		await page
			.locator('#feedzy-import-source')
			.fill('https://example.com/feed');
		await page.getByRole('button', { name: 'Validate Feed' }).click();

		const validationMessage = page.locator('.fz-validation-message');
		await expect(validationMessage).toContainText(responseUrl);
		await expect(validationMessage).toContainText(responseMessage);
		await expect(validationMessage.locator('b')).toHaveCount(0);
	});

	test('importing feed from URL with featured image', async ({
		admin,
		page,
	}) => {
		await admin.createNewPost();

		const importName =
			'Test Title: importing feed from URL with featured image';

		await page.goto('/wp-admin/post-new.php?post_type=feedzy_imports');
		await tryCloseTourModal(page);

		await page
			.getByPlaceholder('Add a name for your import')
			.fill(importName);
		await addFeeds(page, [FEED_URL]);
		await addFeaturedImage(page, '[#item_image]');
		await page
			.getByRole('button', { name: 'Save & Activate importing' })
			.click({ force: true });

		await runFeedImport(page);

		// Select the first post created by feeds import. Check the featured image.
		await page
			.getByRole('link', { name: 'Posts', exact: true })
			.click({ force: true });
		await page
			.locator('#the-list tr')
			.first()
			.locator('a.row-title')
			.click({ force: true });
		// The editor shows "Remove" only when a featured image is set.
		await expect(
			page
				.getByRole('group')
				.filter({ hasText: 'Featured Image' })
				.getByRole('button', { name: 'Remove', exact: true })
		).toBeVisible();
	});

	test('importing feed with chained actions', async ({
		admin,
		page,
		requestUtils,
	}) => {
		await admin.createNewPost();

		const importName =
			'Test Title: importing feed from URL with featured image';

		await page.goto('/wp-admin/post-new.php?post_type=feedzy_imports');
		await tryCloseTourModal(page);

		await page
			.getByPlaceholder('Add a name for your import')
			.fill(importName);
		await addFeeds(page, [FEED_URL]);
		await addContentMapping(
			page,
			wrapSerializedChainedActions(
				serializeChainedActions([
					{
						id: 'trim',
						tag: 'item_content',
						data: {
							trimLength: '30',
						},
					},
				])
			)
		);
		await addFeaturedImage(page, getEmptyChainedActions('item_image'));

		await page
			.getByRole('button', { name: 'Save & Activate importing' })
			.click({ force: true });

		await runFeedImport(page);
		const posts = await getPostsByFeedzy(requestUtils);

		for (const post of posts) {
			expect(post.featured_media).toBeGreaterThan(0);
			expect(post.content.rendered.split(' ').length).toBeLessThanOrEqual(
				30
			);
		}
	});

	test('image gallery for feeds imported with featured image chained actions', async ({
		admin,
		page,
	}) => {
		await admin.createNewPost();

		const importName =
			'Test Title: image gallery for feeds imported with featured image chained actions';

		await page.goto('/wp-admin/post-new.php?post_type=feedzy_imports');
		await tryCloseTourModal(page);

		await page
			.getByPlaceholder('Add a name for your import')
			.fill(importName);
		await addFeeds(page, [FEED_URL]);
		await addFeaturedImage(page, getEmptyChainedActions('item_image'));

		await page
			.getByRole('button', { name: 'Save & Activate importing' })
			.click({ force: true });

		await page.goto('/wp-admin/edit.php?post_type=feedzy_imports');

		await runFeedImport(page);

		// All the imported image should be available in the media library.
		await page.goto('/wp-admin/upload.php');
		await page.waitForSelector('#wp-media-grid');
		await expect(
			page.locator('.attachment').count()
		).resolves.toBeGreaterThan(0); // We should have some imported images.
	});

	test('save featured image action when Tagify has no persistence API', async ({
		page,
	}) => {
		const featuredImgInput =
			'input[name="feedzy_meta_data[import_post_featured_img]"]';
		const pageErrors = [];
		page.on('pageerror', (error) => pageErrors.push(error.message));

		await page.goto('/wp-admin/post-new.php?post_type=feedzy_imports');
		await tryCloseTourModal(page);

		await page.getByRole('button', { name: 'Step 3 Map content ' }).click();

		// Simulate a Tagify build that does not expose the optional persistence API.
		await page.waitForFunction(
			(selector) => Boolean(window.jQuery(selector).data('tagify')),
			featuredImgInput
		);
		await page.evaluate((selector) => {
			const tagify = window.jQuery(selector).data('tagify');
			delete tagify.clearPersistedData;
		}, featuredImgInput);

		// Open the action popup for the featured image tag.
		await page.locator('.fz-image-action-tags .btn-add-fields').click();
		await page
			.locator('.fz-image-action-tags [data-action_popup="item_image"]')
			.click();

		await expect(
			page.getByRole('heading', { name: 'Add actions to this tag' })
		).toBeVisible();

		await page.getByRole('button', { name: 'Skip Actions' }).click();

		// The modal closes and the tag is persisted on the field.
		await expect(
			page.getByRole('heading', { name: 'Add actions to this tag' })
		).not.toBeVisible();
		await expect
			.poll(() =>
				page.evaluate(
					(selector) => document.querySelector(selector).value,
					featuredImgInput
				)
			)
			.toContain('item_image');
		expect(
			pageErrors.filter((message) => message.includes('PersistedData'))
		).toEqual([]);
	});

	test('close Feedzy Action modal when clicking outside', async ({
		page,
	}) => {
		await page.goto('/wp-admin/post-new.php?post_type=feedzy_imports');
		await tryCloseTourModal(page);

		await page
			.getByRole('button', { name: 'Step 3 Map content ' })
			.click();

		await expect(
			page.getByText('Post Title item title Item')
		).toBeVisible();

		await page.getByTitle('item title').getByRole('link').click();

		await expect(
			page.getByRole('heading', { name: 'Add actions to this tag' })
		).toBeVisible();

		await page.locator('body').click({ position: { x: 0, y: 0 } });

		await expect(
			page.getByRole('heading', { name: 'Add actions to this tag' })
		).not.toBeVisible();
	});

	test.describe('Post Taxonomy', () => {
		const TERM = 'category_1';
		const TAXONOMY_REQUEST = '_action=get_taxonomies';

		/**
		 * @param {import('playwright').Page} page The page object.
		 * @return {Promise<void>}
		 */
		const openMapContent = async (page) => {
			await page
				.getByRole('button', { name: 'Step 3 Map content ' })
				.click();
		};

		/**
		 * @param {import('playwright').Page} page The page object.
		 * @return {Promise<void>}
		 */
		const waitForTermsLoaded = async (page) => {
			await expect(
				page.locator('#feedzy_post_terms_loaded')
			).toBeEnabled();
		};

		/**
		 * @param {import('playwright').Page} page The page object.
		 * @return {Promise<string[]>} The selected Post Taxonomy values.
		 */
		const getSelectedTerms = (page) =>
			page
				.locator('#feedzy_post_terms')
				.evaluate((select) =>
					Array.from(select.selectedOptions, (option) => option.value)
				);

		/**
		 * @param {import('playwright').Page} page  The page object.
		 * @param {string[]}                  terms The Post Taxonomy values to select.
		 * @return {Promise<void>}
		 */
		const setSelectedTerms = (page, terms) =>
			page
				.locator('#feedzy_post_terms')
				.evaluate(
					(select, values) =>
						window
							.jQuery(select)
							.val(values)
							.trigger('chosen:updated'),
					terms
				);

		/**
		 * @param {import('playwright').Page} page     The page object.
		 * @param {string}                    postType The post type to switch to.
		 * @return {Promise<void>}
		 */
		const setPostType = (page, postType) =>
			page
				.locator('#feedzy_post_type')
				.evaluate(
					(select, value) =>
						window.jQuery(select).val(value).trigger('change'),
					postType
				);

		/**
		 * Save the import and reopen its edit screen.
		 *
		 * @param {import('playwright').Page} page The page object.
		 * @return {Promise<void>}
		 */
		const saveImport = async (page) => {
			const postId = await page.locator('#post_ID').inputValue();
			await page.evaluate(() => {
				window.onbeforeunload = null;
				window.jQuery(window).off('beforeunload');
			});
			await Promise.all([
				page.waitForURL(/edit\.php\?post_type=feedzy_imports/),
				page.getByRole('button', { name: 'Save', exact: true }).click(),
			]);
			await page.goto(`/wp-admin/post.php?post=${postId}&action=edit`);
			await tryCloseTourModal(page);
		};

		/**
		 * @param {import('playwright').Page} page The page object.
		 * @return {Promise<void>}
		 */
		const createImportWithTerm = async (page) => {
			await page.goto('/wp-admin/post-new.php?post_type=feedzy_imports');
			await tryCloseTourModal(page);
			await page
				.getByPlaceholder('Add a name for your import')
				.fill('Post Taxonomy import');
			await addFeeds(page, [FEED_URL]);
			await openMapContent(page);
			await waitForTermsLoaded(page);
			await setSelectedTerms(page, [TERM]);
			await saveImport(page);
		};

		/**
		 * @param {import('playwright').Page} page  The page object.
		 * @param {string[]}                  terms The expected Post Taxonomy values.
		 * @return {Promise<void>}
		 */
		const expectSavedTerms = async (page, terms) => {
			await openMapContent(page);
			await waitForTermsLoaded(page);
			expect(await getSelectedTerms(page)).toEqual(terms);
		};

		test('keeps terms when saved without opening Map Content', async ({
			page,
		}) => {
			await createImportWithTerm(page);

			await saveImport(page);

			await expectSavedTerms(page, [TERM]);
		});

		test('clears terms removed after they loaded', async ({ page }) => {
			await createImportWithTerm(page);

			await openMapContent(page);
			await waitForTermsLoaded(page);
			await setSelectedTerms(page, []);
			await saveImport(page);

			await expectSavedTerms(page, []);
		});

		test('keeps terms when saved while they are loading', async ({
			page,
		}) => {
			await createImportWithTerm(page);
			// Load once so the flag starts enabled; the reload must disable it.
			await openMapContent(page);
			await waitForTermsLoaded(page);

			let releaseTaxonomies;
			const taxonomiesHeld = new Promise((resolve) => {
				releaseTaxonomies = resolve;
			});
			await page.route(/admin-ajax\.php/, async (route) => {
				if (!route.request().postData()?.includes(TAXONOMY_REQUEST)) {
					return route.fallback();
				}
				await taxonomiesHeld;
				return route.abort();
			});

			await setPostType(page, 'post');
			await expect(
				page.locator('#feedzy_post_terms_loaded')
			).toBeDisabled();
			await saveImport(page);
			releaseTaxonomies();
			await page.unrouteAll({ behavior: 'ignoreErrors' });

			await expectSavedTerms(page, [TERM]);
		});

		test('keeps saved terms past the taxonomy limit', async ({
			page,
			requestUtils,
		}) => {
			// The saved "Uncategorized" sorts between these, so the limit lists only the first.
			const createCategory = (name) =>
				requestUtils.rest({
					method: 'POST',
					path: '/wp/v2/categories',
					data: { name },
				});
			const categories = [
				await createCategory('AAA taxonomy limit'),
				await createCategory('ZZZ taxonomy limit'),
			];

			try {
				await createImportWithTerm(page);
				await page.route(/admin-ajax\.php/, (route) => {
					const body = route.request().postData() ?? '';
					if (!body.includes(TAXONOMY_REQUEST)) {
						return route.fallback();
					}
					return route.fallback({
						postData: `${body}&feedzy_e2e_taxonomy_limit=1`,
					});
				});

				await openMapContent(page);
				await waitForTermsLoaded(page);
				expect(
					await page
						.locator(
							'#feedzy_post_terms optgroup[label="Category"] option'
						)
						.evaluateAll((options) =>
							options.map((option) => option.value).sort()
						)
				).toEqual([`category_${categories[0].id}`, TERM].sort());
				await saveImport(page);

				await expectSavedTerms(page, [TERM]);
			} finally {
				await Promise.all(
					categories.map((category) =>
						requestUtils.rest({
							method: 'DELETE',
							path: `/wp/v2/categories/${category.id}`,
							params: { force: true },
						})
					)
				);
			}
		});

		test('ignores taxonomies of a superseded post type', async ({
			page,
		}) => {
			await createImportWithTerm(page);
			await openMapContent(page);
			await waitForTermsLoaded(page);

			let releaseStale;
			const staleHeld = new Promise((resolve) => {
				releaseStale = resolve;
			});
			await page.route(/admin-ajax\.php/, async (route) => {
				const body = route.request().postData() ?? '';
				if (
					body.includes(TAXONOMY_REQUEST) &&
					body.includes('post_type=page')
				) {
					await staleHeld;
				}
				return route.fallback();
			});

			await setPostType(page, 'page');
			await setPostType(page, 'post');
			await waitForTermsLoaded(page);

			await page.evaluate(() => {
				window
					.jQuery(document)
					.on('ajaxComplete', (event, xhr, settings) => {
						if (String(settings.data).includes('post_type=page')) {
							window.feedzyStaleTaxonomiesHandled = true;
						}
					});
			});
			releaseStale();
			await page.waitForFunction(
				() => window.feedzyStaleTaxonomiesHandled === true
			);

			expect(await getSelectedTerms(page)).toEqual([TERM]);
			await saveImport(page);
			await expectSavedTerms(page, [TERM]);
		});
	});

	test('clearing the errors of a refused run resets its status', async ({
		page,
		requestUtils,
	}) => {
		const suffix = Date.now();
		const author = await requestUtils.createUser({
			username: `feedzy_author_${suffix}`,
			email: `feedzy_author_${suffix}@example.com`,
			password: 'password',
			roles: ['author'],
		});

		try {
			const importName = `Refused run: ${suffix}`;
			await createSampleImport(page, FEED_URL, importName);
			const [job] = await requestUtils.rest({
				path: '/wp/v2/feedzy_imports',
				params: { search: importName },
			});

			// The import keeps the admin as imported-post author, which an Author may not use.
			await requestUtils.rest({
				method: 'POST',
				path: '/feedzy-e2e/v1/import-owner',
				data: { id: job.id, author: author.id },
			});

			await runImportByName(page, importName, { expectSuccess: false });
			await page.reload();

			const statusCell = page.locator(
				`td.feedzy-error-status:has(a[data-dialog="feedzy-errors-found-${job.id}"])`
			);
			await expect(statusCell).toHaveClass(/import-error/);
			await expect(statusCell).toHaveAttribute('data-value', '0');

			await statusCell.locator('a').click();
			await expect(
				page.getByText('You do not have permission to do this.')
			).toBeVisible();
			await page.getByRole('button', { name: 'Clear Log' }).click();
			await expect(
				page.getByText('Removed all error logs.')
			).toBeVisible();

			await expect(statusCell).not.toHaveClass(/import-error/);
			await expect(statusCell).toHaveAttribute('data-value', '-1');
			await expect(statusCell.locator('a')).toHaveText('-');

			// A fresh render shows the same status.
			await page.reload();
			await expect(statusCell).toHaveAttribute('data-value', '-1');
		} finally {
			await requestUtils.rest({
				method: 'DELETE',
				path: `/wp/v2/users/${author.id}`,
				params: { force: true, reassign: 1 },
			});
		}
	});
});
