=== TranslateAll – Visual Website Translation ===
Contributors: seoboostbv
Tags: translation, multilingual, language switcher, visual editor, woocommerce
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 2.0.10
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Translate pages and WooCommerce products in a live visual editor. Add a second language and give visitors a switcher that fits your site.

== Description ==

**Translate your website as you see it.** Open a page, click the text you want to translate, and see your wording in context. TranslateAll is a visual translation plugin for WordPress and WooCommerce. Start with one additional language and give visitors a way to switch.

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

### More languages and multilingual SEO

[TranslateAll Pro and Developer](https://www.gettranslateall.com/plans/) use a separate add-on for additional target languages, automatic translation, and multilingual SEO.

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
