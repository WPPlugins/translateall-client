=== TranslateAll ===
Tags: translation, multilingual, language switcher, woocommerce
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 2.0.8
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Manually translate your WordPress or WooCommerce site into one active target language with a full-screen visual editor.

== Description ==

Translate text in a live page preview, edit a translation across matching text or only on the current page, and switch between desktop and mobile previews.

* Choose one active target language from the language catalogue or define your own.
* Place the language switcher using the TranslateAll block, the shortcode, or a floating button.
* Count translatable words in public pages, posts and WooCommerce product content.
* Switch target languages while keeping the translations you previously saved.

The editor and word counter run on your WordPress site. This plugin uses no external service for translation and requires no account or license key.

== Installation ==

1. Install and activate TranslateAll. For a ZIP installation, go to Plugins > Add New Plugin > Upload Plugin.
2. Go to TranslateAll > Talen and save your target language.
3. Open a public page while signed in as an administrator and select Pagina vertalen from the WordPress toolbar.
4. Select text in the live preview, enter your translation and save. Open TranslateAll > Taalkiezer to configure the visitor-facing selector.

== Frequently Asked Questions ==

= Where are my translations stored? =

They are stored in your WordPress database. Changing the active language does not erase saved translations. Back up your database before replacing any plugin.

= How does TranslateAll use browser preferences? =

If enabled in TranslateAll > Talen, the plugin can suggest a matching language and use a first-party cookie to remember a visitor's selection. You can turn off browser suggestions and remembering a language independently.

= Can I replace TranslateAll 1.x with this plugin? =

Yes, if your existing installation uses the translateall-client plugin folder. Back up your database and install the ZIP over that plugin when prompted. Saved translations and language choices use the same database records. If you have a Pro or Developer plan, follow the installation guide supplied with your add-on.

== Changelog ==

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
