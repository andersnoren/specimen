=== Specimen – Style Variation Switcher for Block Themes ===
Contributors: Anlino
Tags: style variations, block themes, theme development, global styles, site editor
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Try a block theme’s style variations on the front end, in any combination. Built for theme developers and theme demo sites.

== Description ==

Specimen is a tool for people who build block themes. It puts a theme’s styles, color presets and typography presets in a panel on the front end, so you can try every combination on real pages, without going through the Site Editor and without saving anything.

For each combination, it shows what you’d otherwise check by hand: the contrast of text, links and buttons, the palette, and which fonts load and how large their files are. On local sites, it also finds problems in your presets that WordPress doesn’t report.

On a theme’s demo site, visitor mode gives everyone the same switcher, so people can see the theme in all its styles before they install it.

Switching only affects the person who switches, and the site’s own styles stay exactly as they are. Pages are built by WordPress itself, so each combination looks exactly as it would if it were chosen in the Site Editor.

= For building and testing a theme =

* Switch between styles, color presets and typography presets in any combination, from the admin bar or a floating button. Your choice follows you across pages and visits.
* See the contrast of text, links, buttons and other color pairs for each preset, checked against the accessibility guidelines (WCAG). Presets with low contrast are marked with a dot.
* See the palette for each preset, and copy any color as a value or as a CSS variable.
* See which fonts each preset loads and how large their files are, and the font sizes it sets.
* On local and development sites, view the theme’s `theme.json`, each preset’s file and the merged JSON, and check for issues WordPress doesn’t report, such as invalid JSON, presets that styles use but nothing defines, missing font files and duplicate titles.
* Go straight to the matching section of the Site Editor to edit a preset’s colors or typography.

= For theme demo sites =

* Visitor mode lets visitors switch styles. It works behind page caches, and pages with a choice in the address ask search engines not to index them.
* Open the switcher from a button of your own, such as one in a demo bar, and add your own links to its menu, such as “Get this theme”.
* Link to any page in a given style, for “See it in Dark” links.
* Choose which user roles can switch.

= On any site =

* Works with child themes, on phones, with a keyboard and in right-to-left languages.
* Site owners can use it to try their theme’s styles before choosing one in the Site Editor.

= For developers =

The plugin has filters, actions, template functions and JavaScript events for building your own buttons and links, changing which variations are offered, and fitting the switcher into a theme or a demo bar. They’re documented in the readme on GitHub: https://github.com/andersnoren/specimen#readme

== Installation ==

1. Install the plugin from Plugins › Add Plugin, or upload it to `/wp-content/plugins/`, and activate it.
2. Activate a block theme with style variations.
3. Open your site and choose “Styles” in the admin bar.

The settings are under Appearance › Specimen.

== Frequently Asked Questions ==

= Where is the switcher? =

On your site, as “Styles” in the admin bar, for the users chosen in its settings. Visitors, and anyone with the admin bar turned off, get a “Styles” button in the bottom corner instead. With the placement set to the floating button, everyone gets the button.

It shows on block themes that have style variations, and never in the admin.

= What’s the difference between styles, color presets and typography presets? =

A style changes the whole look: colors, fonts, spacing and more. A color preset changes only the colors, and a typography preset only the fonts, so they can be combined with each other and with a style, the same way as in the Site Editor.

Picking a style starts over from it, so the colors and fonts go back to that style’s own.

= Does switching change my site for everyone? =

No. A choice only applies to the person who made it, in their own browser. Your site’s styles stay as they are.

To keep a combination for everyone, pick it in the Site Editor, under Styles. “Edit styles” in the switcher’s menu (⋮) takes you there.

= What’s in the switcher’s menu? =

The ⋮ menu at the top of the switcher has “Edit styles”, which opens the Site Editor’s styles (for users who can edit the theme), “Plugin settings”, which opens the plugin’s settings (for users who can change them), “Copy link”, which copies the page’s address with your choice in it, for sharing, and “Reset styles”, which goes back to your site’s own styles. Visitors get “Copy link” and “Reset styles”.

= What do the details show? =

“Details” next to Colors and Typography shows what the current choice uses, with the group’s choices at the top, so you can compare them without going back.

For colors: how many of the color pairs the theme sets pass AA under the accessibility guidelines (WCAG), and each pair’s contrast. The pairs are text, links, headings, buttons and captions, their hover colors, and blocks with a background of their own. Then the palette: click a color’s value to copy it, or its slug to copy its CSS variable, like `var(--wp--preset--color--base)`.

For typography: each font with a sample, the weights and styles it loads, how many files that takes and their size, and whether the styles use it at all, since WordPress loads it either way. Then the font sizes, with the range of fluid ones.

The palette and the font sizes are folded at first; open them to see the colors and sizes. Users who can edit the theme also get a pencil that opens the section in the Site Editor, and a red dot on color presets with pairs below AA. Visitors see the details only when “Show color and font details to visitors” is on.

= What are the developer tools? =

On local and development sites, users who can edit the theme get a Developer section in the switcher’s ⋮ menu. It shows the theme’s `theme.json`, the file of each picked preset, and the merged JSON WordPress uses for the current choice, in a viewer with line numbers. The files open in your code editor, Visual Studio Code by default.

“Check for issues” looks for problems WordPress doesn’t report: files that aren’t valid JSON, presets that styles use but nothing defines, missing font files, presets with the same title, and presets WordPress lists under Styles instead of Colors or Typography. Each issue opens its file at its line.

= Can I use the switcher with a keyboard? =

Yes. Tab moves between the groups, the arrow keys move between the choices in a group, and Enter or Space picks one. Escape closes the menu or the switcher. The name of each choice shows as you move.

= Why does the page reload when I pick something? =

So that WordPress builds the page with the new styles, exactly as it would if they were your site’s own. That way everything follows along: fonts, block styles, and anything your theme or other plugins do with the styles.

= How do visitors’ choices work with page caches? =

A visitor’s choice is added to the page address, like `?specimen=…`, and kept in their browser, so the links they follow on your site carry it along.

Page caches treat an address with a choice as a page of its own, or skip the cache for it. A cache or CDN that ignores query strings would show every visitor the default styles. If that happens, set it to take the `specimen` parameter into account.

= Will pages with a style choice show up in search results? =

No. Pages with a choice in the address ask search engines not to index them, and posts and pages point them to the address without the choice.

= What if a visitor has JavaScript turned off? =

The switcher needs JavaScript. Without it, visitors see your site’s own styles.

= Why don’t I see the switcher? =

It only shows when all of these are true: the active theme is a block theme, the theme has style variations, and you are logged in with one of the roles chosen in its settings, or visitors are allowed to switch. The notice at the top of its settings page (Appearance › Specimen) says what the switcher offers for your theme.

= Does it work with child themes? =

Yes. Like the Site Editor, the switcher offers the parent theme’s style variations as well as the child theme’s own. If both have a variation file with the same name, the child theme’s is used.

= Why don’t block style variations show up? =

Block style variations, like a theme’s alternative look for buttons or groups, belong to single blocks rather than the whole site, so you choose them in the editor. They still change along with a style or preset that changes them.

= Does the plugin use cookies or track visitors? =

Logged-in users who can switch get one cookie, holding only the variations they picked for each theme. Visitors’ choices are kept in their browser’s local storage.

Nothing is sent anywhere, and nothing about visitors is stored on your site.

= What does the plugin store on my site? =

Its settings, and a copy of the block styles for each combination of variations that has been viewed, for up to 20 combinations at a time, kept for a day, so pages with a choice load as fast as other pages. On sites with a persistent object cache, WordPress keeps the copies there instead. Your theme’s styles and anything you’ve saved in the Site Editor are never changed.

= Will it slow my site down? =

For people who haven’t picked anything, the plugin only checks whether they can switch. A page with a choice is built like any other page. The first time a combination is shown, its block styles are built and saved, and after that the saved copy is used.

= What happens when I delete the plugin? =

Its settings and saved block styles are removed. Cookies and browser storage are left in people’s browsers, where they do nothing without the plugin.

= Is there documentation for developers? =

Yes, in the plugin’s readme on GitHub (https://github.com/andersnoren/specimen#readme): its filters and actions, template functions for your own buttons and links, buttons that pick a style, body classes, JavaScript events, and the developer tools for theme authors.

== Screenshots ==

1. Pick a style, a color preset and a typography preset, and see them combined on real pages.
2. Every page follows the combination, built by WordPress itself, so templates, patterns and blocks all show it.
3. See the contrast of the current colors and copy any color from the palette.
4. See the fonts in use, what they cost to load, and the font sizes.
5. On local and development sites, view the theme’s JSON and check presets for problems.
6. Let visitors switch styles on theme demo sites. A visitor’s choice is kept in the page address, so it works behind page caches.
7. Choose who can switch, and where the switcher shows.

== Privacy ==

Logged-in users who can switch get one cookie, holding only the style variations they picked for each theme. Visitors’ choices are kept in their browser’s local storage and in the page address. The plugin sends nothing anywhere and stores nothing about visitors on your site.

== Changelog ==

= 1.0.1 =
* Clearer strings and translator comments, for translations on translate.wordpress.org.

= 1.0.0 =
* First release.
