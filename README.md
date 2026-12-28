# OPTranslations

**Puts your site in other languages: the original on one side, your translation on the other.**

You write the page once. OPTranslations takes its sentences and puts them in front of you, one under the other: you write each in the other language, and the translated page is made with the same layout and the same pictures.

Requires WordPress 6.4 and PHP 7.4, or newer. Tested up to WordPress 7.2. Part of OpenPlugWP: open source WordPress plugins, written from scratch.

![A page being translated: the original on the left, the translation on the right](.github/screenshot.png)

## What it does

- Any number of languages, each with its own address, such as /en/ or /de/, or with its own domain. The addresses of your main language never change.
- Translate on the site itself: open a page, press "Translate" in the bar at the top, press a sentence, and write it. The page changes while you type. Menus and the words of the theme and of plugins too.
- Original and translation side by side, with the page next to them that changes while you write. For pages made with blocks and with the classic editor.
- It saves by itself. What you change on a page that is online waits until you press Update. Each sentence keeps its earlier versions, and you can go back to what is online.
- When you change the original, it tells you which sentences to look at again, and what they said before. The others stay translated and online. If you only change pictures or layout, the translated pages follow by themselves.
- A sentence translated once is ready on every other page that has it.
- A glossary: words never to translate, words always translated in the same way, formal or informal for each language. The editor tells you when a translation does not follow it.
- A dashboard with the progress of each language, filters, search, and the same thing done for many pages together: prepare, give to a person, publish, update, leave out.
- Tasks: give pages to a person with a date and a note, check them, approve or send them back. The role Translator changes only translations, only in the languages you choose.
- Improve translations: read what a machine wrote from every page, find and replace everywhere with a preview, find what does not follow the glossary, and the prices, years, phones and emails that are not those of the original.
- Translate with your own AI: it reads and writes many pages and languages in one call, with your tone and your words. What it writes is a draft marked until a person has read it, and it does not replace what a person wrote unless you ask.
- Or a first version by DeepL, Google, Microsoft or the AI connected to WordPress. First you see how much there is to send, and about how much it costs when we know the price. What arrives is to read, never online by itself.
- Fields and pages of options of ACF, custom fields, and the titles and descriptions of OPSeo. Field by field: translate, the same in every language, or each language its own.
- Forms, popups, tables and other pieces used inside pages can have a language, and pages find the right one by themselves. A form of OPForms stays one: you translate its texts, and the answers arrive in your language.
- Another picture, file or link for one language, while the page goes on following the original. Texts of the pictures in each language, without copying the library.
- Texts of the site: menus, categories with their descriptions, options, the words of the theme and of plugins, also with parts that change, such as "Posted by Maria". It finds them by reading the code, or when you press them on the site.
- The words of the addresses too: /projects/ can be /en/works/. The old addresses lead to the new ones.
- One menu for all the languages, and links that lead to the same language on the whole page. A switcher that says when a page is not translated, and leads to the nearest one.
- If you want: a line that offers visitors the language of their browser, flags next to the names, links to the other languages around the posts.
- Search, archives, feeds and REST in the right language. Search engines are told which pages are the same in another language.
- Files for who translates outside the site, in XLIFF and CSV, with a preview when they come back.
- Brings in the translations of a site made with another plugin for languages: first a look that changes nothing, then small steps, and a way to undo.
- The shop, experimental and off by default: products, cart, checkout, account and order emails in every language. Each product stays one: price, stock and SKU are always those of the original.
- Visitors see nothing of a language until you publish its first page.

## Install

Clone the repository into the plugins folder of your site, then activate OPTranslations from the Plugins page:

```
git clone https://github.com/openplugwp/openplug-translations.git wp-content/plugins/openplug-translations
```

Without git: **Code → Download ZIP**, unzip it, rename the folder to `openplug-translations` and copy it to `wp-content/plugins`.

## First steps

1. Go to **Translations** in the menu of WordPress and choose your languages.
2. Say whether to download the words of WordPress, and where visitors change language.
3. Your home page opens: write next to each sentence, then press **Publish**. The language is online.
4. **Next** opens the page after that. You can stop at any time: the dashboard says what is left, and starts from there.

If an AI does it for you, ask it to begin with the action `guide`: it explains how to translate the whole site, step by step.

## Your data

- Every translation is a page of WordPress, linked to its original. The original is never changed by a translation.
- Its own database tables: the links between pages with their sentences, the texts that are not pages, the sentences already translated, the glossary, the earlier versions, the tasks, and the notes of an import. Some hidden fields on the pages, two hidden taxonomies with the language of each page and category, a role, and a few options.
- The texts of the pages of options are where ACF keeps them for each language.
- Without a key it contacts only WordPress.org, and only if you ask for the language files: it receives the language, the version of your WordPress and the address of the site, as WordPress does at each update.
- With a key of DeepL, Google or Microsoft, that service receives the texts you ask to translate and the two languages, only when you press the button and say yes, or when an original changes if you turned that on in the settings. DeepL also gets the title and a piece of the page, your tone and your glossary. We also ask it whether the key is good and, with DeepL, how many characters are left. The key is encrypted in the database.
- If you choose the AI connected to WordPress, its provider receives the texts, a piece of the page, what you wrote about the site, the tone and the glossary. You pay your provider.
- The check of a domain opens that domain, when you press the button. The line that offers another language remembers "Close" only in the browser of the visitor.
- A translator gets an email when you give them pages, sent by your site. You can turn it off.
- If you turn the plugin off while translated pages are online, it asks whether to leave them or to make them drafts. Drafts go back online with one button.
- Deleting the plugin removes its tables, taxonomies, role and options. The texts of the pages of options stay where ACF keeps them. **Translated pages are your work, so they stay, as drafts**, or go to the Trash if you chose so in the settings.
- If the folder is removed by FTP, no code of ours runs: translated pages stay online among the others.
- The copy from openplugwp.com asks our site for the list of the new versions, when WordPress looks for its own. The list is the same for everybody: the question does not say which site asks, nor which plugins it has. `add_filter( 'openplug_updates', '__return_false' );` turns it off.

## What it leaves out

- Pages made with a page builder are copied whole, and translated in the builder.
- Texts inside pictures, and those that arrive after the page has loaded.
- Texts written in a template without a translation function are found only on the page, or when you add them.
- Themes written for another plugin for languages find the answers they ask for most, but not all: a theme that uses its internal objects needs a change.
- A domain for each language does not work on a network of sites, nor with plain addresses such as ?p=12.
- The short sentences for visitors, such as "This page is not in German", are in 32 languages. Elsewhere there is only the name of the language.
- The shop has one currency. Subscriptions, bookings and bundles of products are not translated. With a page cache, leave cart, checkout and account out of it in every language.
- Running next to another plugin for languages: it does nothing for visitors until that one is off.

## For developers

- What the plugin can do is described for programs and AI too: `GET /wp-json/openplug/v1/actions` lists every action with what it needs, `POST /wp-json/openplug/v1/actions/openplug-translations/{action}` does it. With WP-CLI: `wp openplug actions --user=<login>`. From WordPress 6.9 they are also abilities. Always with the permissions of who is signed in.
- `openplug_translations_types` and `openplug_translations_taxonomies` choose what has a language.
- `openplug_translations_block_texts` says which settings of a block are texts.
- `openplug_translations_fields` says which custom fields are texts to translate.
- `openplug_translations_translate` lets another service write the first version. `openplug_translations_service_language` and `openplug_translations_price` change the name of a language and the price we use.
- `OPENPLUG_TRANSLATIONS_KEY` in wp-config.php holds the key of the service, in place of the settings.
- For a switcher of your own: the filter `openplug_language_links` gives the languages of the page (name, short, url, current, exact, note). `do_action( 'openplug_language_switcher' )` and `[openplug_languages]` print ours.
- `data-openplug-keep` on a link leaves its address as it is. `data-openplug-own` on an element says that its texts are already in the right language.
- A request to REST or AJAX made by a theme says its language with `lang=en`.
- `OpenPlug\Translations\register_text( $domain, $name, $value )` and `translate_text( $value, $domain, $name )` are for texts kept in a setting of yours. The filter `openplug_texts` adds many of them together.
- The file `wpml-config.xml` that many themes and plugins carry is read: it says which fields and which settings of the blocks are texts.
- `openplug_translations_rivals`, `openplug_translations_shop_types`, `openplug_translations_same_fields`, `openplug_translations_functions`, `openplug_translations_clear_caches` and `openplug_translations_flag_url` change what we recognise, copy, read and clear.
- `define( 'OPENPLUG_TRANSLATIONS_DOMAINS', false );` in wp-config.php brings every language back to its folder, if a domain does not work any more.
- `openplug_translations_skip_fields` chooses the custom fields a new translation does not take from the original.
- `openplug_translations_is_built` says whether a page is made with a page builder.
- `openplug_translations_saved`, `openplug_translations_visibility` and `openplug_translations_language_added` tell when something happened.
- `openplug_translations_capability` chooses who may translate: `edit_pages` by default, so Editors too, besides the Translators. Languages and settings are for administrators.
- `openplug_lang` in a query chooses the language by hand: a code, or `all`. In REST it is `lang`.

How a page is read is in `includes/reader.php`: only the bytes of a translated sentence change, all the others stay the ones of the original.

## Tests

They need Node 22, WP-CLI and a throwaway WordPress with only this plugin active, user and password `admin`. **Never run them on a real site**: they change content, and at the end they delete the plugin.

```
SITE_URL=http://localhost:8080 SITE_PATH=/path/to/wordpress WP=wp node tests/test.mjs
```

The other parts are run one by one, in the same way: `tests/actions.mjs` (what an AI can do, and what a translator can’t), `tests/automatic.mjs` (translation services, played: nothing leaves the computer), `tests/import.mjs` (coming from another plugin and going back; with Polylang on the site it tries that too), `tests/more.mjs` (forms, domains, other programs; it needs OPForms and Advanced Custom Fields), `tests/shop.mjs` (it needs WooCommerce) and `tests/screens.mjs` (every screen, on a computer and on a phone; it needs Chrome).

`tests/browser.mjs` takes a small brochure site through the real screens, from the first step to what visitors see, in a hidden Chrome. Without Chrome it is skipped.

## Contributing

Issues and pull requests are welcome, in English. For a new feature, open an issue first: every plugin does one job, and stays small on purpose.

Some files are the same in every OpenPlugWP plugin and are not changed here: `includes/suite.php`, `includes/actions.php`, `includes/settings.php`, `includes/settings.css`, `includes/settings.js`, `includes/leave.php` and `tests/lib.mjs`.

What changed in each version is in the changelog of [readme.txt](readme.txt).

## License

[GPL-2.0-or-later](LICENSE)
