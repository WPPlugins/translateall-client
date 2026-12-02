=== TranslateAll – Visual & AI Website Translation ===
Contributors: seoboostbv
Tags: translation, multilingual, language switcher, visual editor, woocommerce
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 2.0.11
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Translate WordPress and WooCommerce in a visual editor. Start with 3,000 free AI translation words and add a language switcher.

== Description ==

**Translate your WordPress or WooCommerce site right on the page.** Click the text you want to translate and review your wording in the visual editor. With optional TranslateAll AI, you can get a first draft for up to **3,000 source words free**, then edit it in place. Choose one additional language and help visitors switch between versions of your site.

### Make your first translation

1. **Pick a language.** Choose one target language from the catalogue or add a custom locale.
2. **Translate in context.** Open a public page and select **Translate page** in the WordPress toolbar. Click a heading, button label or product description, enter your translation, and save.
3. **Add a language switcher.** Use a floating button, the TranslateAll language switcher block, or the `[translateall_language_switcher]` shortcode. Choose how it appears on desktop and mobile.

[Watch the captioned walkthrough](https://www.gettranslateall.com/docs/#wordpress-walkthrough) to see a page translated from English into French.

### Built for everyday site edits

* **Full-screen editor.** See the page alongside your translation controls and check desktop and mobile previews.
* **Page-specific or site-wide wording.** Update a phrase on a single page or reuse your wording wherever the same text appears.
* **WooCommerce product content.** Translate visible product titles, descriptions, labels, and other text you can select in the editor.
* **Flexible switcher.** Choose language names, codes, flags, and a layout that fits your site. You can also enable browser language suggestions.
* **Word counter.** Estimate how much publicly visible text remains to be translated.
* **Translations stored on your site.** Your translations are saved in your WordPress database. Free manual translation requires no account, license key, or external translation service.

### Automatic AI translation with 3,000 free words

Your free TranslateAll account includes a one-time allowance of **3,000 source words** for one site and one active target language at a time. Request a site key in your account, then connect it and enable automatic translation under **TranslateAll → Free AI** in WordPress. [Open your TranslateAll account](https://www.gettranslateall.com/my-account/translateall/).

TranslateAll AI fills missing translations for eligible public pages, posts and products as visitors open them. If you switch your active target language, the same key and remaining allowance apply. You can edit AI translations in the visual editor. After you use your allowance, saved translations stay on your site and you can keep translating manually.

Use readable permalinks for posts, pages and products. Free AI requires OpenSSL to store the site key and a working WordPress cron to process visits in the background.

The optional service receives eligible public text, the target language, the site address, and the site key needed to authenticate requests. TranslateAll uses OpenAI to produce translations and records the number of source words processed. The service is subject to the [TranslateAll privacy policy](https://www.gettranslateall.com/privacy-policy/) and [sales terms](https://www.gettranslateall.com/sales-terms/).

### More languages and multilingual SEO

[TranslateAll Pro and Developer](https://www.gettranslateall.com/plans/) use a separate add-on for additional target languages, higher annual AI allowances, site-wide translation workflows, and multilingual SEO.

== Installation ==

1. In WordPress, go to **Plugins → Add New Plugin**, search for **TranslateAll**, then select **Install Now** and **Activate**.
2. Open **TranslateAll → Languages**, choose your target language, and save it.
3. While signed in as an administrator, open the public page you want to translate and select **Translate page** in the WordPress toolbar.
4. Select some text in the preview, enter your translation, and save it.
5. Open **TranslateAll → Language switcher** to choose how visitors switch languages.

See the [setup guide](https://www.gettranslateall.com/docs/) for more details.

== Frequently Asked Questions ==

= How many languages can I use in Free? =

You can choose one active target language alongside your site’s original language. Changing the active target language keeps the translations you previously saved.

= Does Free work with WooCommerce? =

Yes. Open a public product page in the visual editor to translate selectable text such as the product description. Check the result using the language switcher on the published page.

= How many free AI translation words do I get? =

Your account includes 3,000 source words once for one site. The service translates into one active target language at a time. If you need a larger AI allowance, see the [Pro and Developer plans](https://www.gettranslateall.com/plans/).

= Where are my translations stored? =

Your translations stay in your WordPress database. Include the database in your backups when you move or update your site.

= How does TranslateAll use browser preferences? =

Under **TranslateAll → Languages**, you can enable suggestions based on the visitor’s browser language and use a first-party cookie to remember the visitor’s choice. You can turn these options on or off independently.

= Can I upgrade from TranslateAll 1.x? =

Yes. If your installation uses the `translateall-client` plugin folder, back up your database before updating. Existing translations use the same database records. Pro and Developer customers should follow the installation guide supplied with the commercial add-on to retain access to paid features.

== Screenshots ==

1. Edit a translation in the full-screen visual editor and preview it on the page.
2. Pick the additional language for your site.
3. Configure the language switcher layout and placement.

== Changelog ==

= 2.0.11 =
* Added optional TranslateAll AI for visited public pages with a 3,000-word free allowance.
* Free AI follows your selected target language with the same site key and remaining AI words.
* Improved the layout and readability of the visual editor and settings screens.
* Updated the TranslateAll logo in the dashboard and visual editor.

= 2.0.10 =
* Refreshed the plugin display name and WordPress.org listing.

= 2.0.8 =
* Added English and Dutch localization for the plugin dashboard and visual editor.

= 2.0.7 =
* Apply frontend translations through WordPress's template output filter when available, with template-scoped buffering on WordPress 6.8.

= 2.0.6 =
* Keep the selected language and saved product translations when WooCommerce updates the cart or mini-cart.

= 2.0.5 =
* Allow extensions to protect words split across inline HTML in existing page translations.

= 2.0.4 =
* Added an extension hook for validating rendered translations.

= 2.0.3 =
* Reuse the public translation dictionary for language suggestions and document the database and compatibility exceptions reported by Plugin Check.

= 2.0.2 =
* Hardened handling of URL parameters, request headers, form data and translation database queries.

= 2.0.1 =
* Explicitly allowlisted language switcher HTML and added translator context for its accessible label.

= 2.0.0 =
* Standalone visual editor, language switcher and word counter for manual translation.
* Maintains compatibility with existing TranslateAll translation records and language settings.
