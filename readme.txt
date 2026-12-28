=== OPTranslations ===
Contributors: openplugwp
Tags: translation, multilingual, languages, hreflang, language switcher
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Puts your site in other languages: the original on one side, your translation on the other.

== Description ==

You write the page once. OPTranslations takes its sentences and puts them in front of you, one under the other: you write each in the other language, and the translated page is made with the same layout and the same pictures.

= Features =

* Any number of languages, each with its own address, such as /en/ or /de/, or with its own domain. The addresses of your main language never change.
* Translate on the site itself: open a page, press "Translate" in the bar at the top, press a sentence, and write it. The page changes while you type. Menus and the words of the theme and of plugins too.
* Original and translation side by side, with the page next to them that changes while you write. For pages made with blocks and with the classic editor.
* It saves by itself. What you change on a page that is online waits until you press Update. Each sentence keeps its earlier versions, and you can go back to what is online.
* When you change the original, it tells you which sentences to look at again, and what they said before. The others stay translated and online. If you only change pictures or layout, the translated pages follow by themselves.
* A sentence translated once is ready on every other page that has it.
* A glossary: words never to translate, words always translated in the same way, formal or informal for each language. The editor tells you when a translation does not follow it.
* A dashboard with the progress of each language, filters, search, and the same thing done for many pages together: prepare, give to a person, publish, update, leave out.
* Tasks: give pages to a person with a date and a note, check them, approve or send them back. The role Translator changes only translations, only in the languages you choose.
* Improve translations: read what a machine wrote from every page, find and replace everywhere with a preview, find what does not follow the glossary, and the prices, years, phones and emails that are not those of the original.
* Translate with your own AI: it reads and writes many pages and languages in one call, with your tone and your words. What it writes is a draft marked until a person has read it, and it does not replace what a person wrote unless you ask.
* Or a first version by DeepL, Google, Microsoft or the AI connected to WordPress. First you see how much there is to send, and about how much it costs when we know the price. What arrives is to read, never online by itself.
* Fields and pages of options of ACF, custom fields, and the titles and descriptions of OPSeo. Field by field: translate, the same in every language, or each language its own.
* Forms, popups, tables and other pieces used inside pages can have a language, and pages find the right one by themselves. A form of OPForms stays one: you translate its texts, and the answers arrive in your language.
* Another picture, file or link for one language, while the page goes on following the original. Texts of the pictures in each language, without copying the library.
* Texts of the site: menus, categories with their descriptions, options, the words of the theme and of plugins, also with parts that change, such as "Posted by Maria". It finds them by reading the code, or when you press them on the site.
* The words of the addresses too: /projects/ can be /en/works/. The old addresses lead to the new ones.
* One menu for all the languages, and links that lead to the same language on the whole page. A switcher that says when a page is not translated, and leads to the nearest one.
* If you want: a line that offers visitors the language of their browser, flags next to the names, links to the other languages around the posts.
* Search, archives, feeds and REST in the right language. Search engines are told which pages are the same in another language.
* Files for who translates outside the site, in XLIFF and CSV, with a preview when they come back.
* Brings in the translations of a site made with another plugin for languages: first a look that changes nothing, then small steps, and a way to undo.
* The shop, experimental and off by default: products, cart, checkout, account and order emails in every language. Each product stays one: price, stock and SKU are always those of the original.
* Visitors see nothing of a language until you publish its first page.

= Nothing is lost =

Translated pages are real pages of WordPress. The original is never changed by a translation. If you turn the plugin off, it asks what to do with the pages that are online: leave them, or make them drafts and bring them back later with one button.

= What it leaves out =

* Pages made with a page builder are copied whole, and translated in the builder.
* Texts inside pictures, and those that arrive after the page has loaded.
* Texts written in a template without a translation function are found only on the page, or when you add them.
* Themes written for another plugin for languages find the answers they ask for most, but not all: a theme that uses its internal objects needs a change.
* A domain for each language does not work on a network of sites, nor with plain addresses such as ?p=12.
* The short sentences for visitors, such as "This page is not in German", are in 32 languages. Elsewhere there is only the name of the language.
* The shop has one currency. Subscriptions, bookings and bundles of products are not translated. With a page cache, leave cart, checkout and account out of it in every language.
* Running next to another plugin for languages: it does nothing for visitors until that one is off.

= For developers =

* What the plugin can do is described for programs and AI too: `GET /wp-json/openplug/v1/actions` lists every action with what it needs, `POST /wp-json/openplug/v1/actions/openplug-translations/{action}` does it. With WP-CLI: `wp openplug actions --user=<login>`. From WordPress 6.9 they are also abilities. Always with the permissions of who is signed in.
* `openplug_translations_types` and `openplug_translations_taxonomies` choose what has a language.
* `openplug_translations_block_texts` says which settings of a block are texts.
* `openplug_translations_fields` says which custom fields are texts to translate.
* `openplug_translations_translate` lets another service write the first version. `openplug_translations_service_language` and `openplug_translations_price` change the name of a language and the price we use.
* `OPENPLUG_TRANSLATIONS_KEY` in wp-config.php holds the key of the service, in place of the settings.
* For a switcher of your own: the filter `openplug_language_links` gives the languages of the page (name, short, url, current, exact, note). `do_action( 'openplug_language_switcher' )` and `[openplug_languages]` print ours.
* `data-openplug-keep` on a link leaves its address as it is. `data-openplug-own` on an element says that its texts are already in the right language.
* A request to REST or AJAX made by a theme says its language with `lang=en`.
* `OpenPlug\Translations\register_text( $domain, $name, $value )` and `translate_text( $value, $domain, $name )` are for texts kept in a setting of yours. The filter `openplug_texts` adds many of them together.
* The file `wpml-config.xml` that many themes and plugins carry is read: it says which fields and which settings of the blocks are texts.
* `openplug_translations_rivals`, `openplug_translations_shop_types`, `openplug_translations_same_fields`, `openplug_translations_functions`, `openplug_translations_clear_caches` and `openplug_translations_flag_url` change what we recognise, copy, read and clear.
* `define( 'OPENPLUG_TRANSLATIONS_DOMAINS', false );` in wp-config.php brings every language back to its folder, if a domain does not work any more.
* `openplug_translations_skip_fields` chooses the custom fields a new translation does not take from the original.
* `openplug_translations_is_built` says whether a page is made with a page builder.
* `openplug_translations_saved`, `openplug_translations_visibility` and `openplug_translations_language_added` tell when something happened.
* `openplug_translations_capability` chooses who may translate: `edit_pages` by default, so Editors too, besides the Translators. Languages and settings are for administrators.
* `openplug_lang` in a query chooses the language by hand: a code, or `all`. In REST it is `lang`.

== Frequently Asked Questions ==

= Does the automatic translation cost something? =

Not to us: the plugin is free, and so is this part. The services ask for money over a certain number of characters, and you pay them. Before starting you see words and characters, and about how much it costs when we know the price. The exact price is the one in your account with them.

= What happens if I turn it off? =

If translated pages are online, it asks first. "Only for a moment" changes nothing: until you turn it on again, the languages may appear mixed. "I am leaving" makes the translated pages drafts, and one button brings them back.

= And if I delete it? =

Translated pages stay as drafts, or go to the Trash if you chose so in the settings. The links between the languages are deleted. If the folder is removed by FTP, nothing of ours runs and the translated pages stay online among the others: turn the plugin off from the Plugins page first.

= Can two pages have the same address in two languages? =

Yes: /contact/ and /en/contact/ can both exist. If you turn the plugin off, WordPress finds only one of two pages with the same word: this is one more reason to say "I am leaving", that makes the translated pages drafts.

= I read "Read more" in the wrong language. Where do I change it? =

In Translations, Texts of the site, Theme and plugins: look for "Read more", write yours, press Save. Or open the site from there and press the word where you see it.

== External services ==

None, until you choose one of these.

WordPress.org, only if you ask for the language files of WordPress: dates and words such as "Search". It receives the language, the version of your WordPress and the address of the site, as when you change the language in Settings, General.

DeepL (api.deepl.com or api-free.deepl.com), Google (translation.googleapis.com) or Microsoft (api.cognitive.microsofttranslator.com, or the address of your region under api.cognitive.microsoft.com), only if you enter a key of theirs. They receive the texts you ask to translate and the two languages, when you press the button and say yes, or when an original changes if you turned that on. DeepL also receives the title and a piece of the page, your tone and your glossary. Not the address of the site in the request, though any server sees the address it is contacted from. We also ask whether the key is good and, with DeepL, how many characters are left. Their terms: [DeepL](https://www.deepl.com/pro-license), [Google Cloud](https://cloud.google.com/terms), [Microsoft](https://azure.microsoft.com/support/legal/). Their privacy: [DeepL](https://www.deepl.com/privacy), [Google](https://policies.google.com/privacy), [Microsoft](https://privacy.microsoft.com/privacystatement).

The provider of the AI connected to WordPress, only if you choose it as the service: it receives the texts, a piece of the page, what you wrote about the site, the tone and the glossary. Its terms are those you accepted when you connected it.

The domain of a language, when you press "Check the domain".

== Changelog ==

= 1.1.0 =
* From openplugwp.com: new versions show in Dashboard, Updates, and install with a click. Each one is signed, and one that is not ours is refused.

= 1.0.1 =
* Ready for the WordPress.org directory: the actions for AI tools are offered only where WordPress knows them.
* Its description lists the other services it can contact, what they receive and when.

= 1.0.0 =
* First public version.
