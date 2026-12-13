# Specimen

[![WordPress.org plugin version](https://img.shields.io/wordpress/plugin/v/specimen-style-switcher?label=WordPress.org&logo=wordpress&logoColor=white)](https://wordpress.org/plugins/specimen-style-switcher/)
[![License: GPL v2 or later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)](https://www.gnu.org/licenses/gpl-2.0.html)
[![WordPress 6.6+](https://img.shields.io/badge/WordPress-6.6%2B-3858e9?logo=wordpress&logoColor=white)](https://wordpress.org/download/)
[![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777bb4?logo=php&logoColor=white)](https://www.php.net/)

![Specimen: style variation switcher for block themes](.wordpress-org/banner-1544x500.png)

A style variation switcher for block themes.

Specimen puts a block theme’s styles, color presets and typography presets in a panel on the front end, so you can try every combination on real pages, without going through the Site Editor and without saving anything. It’s built for people who make block themes, and for theme demo sites.

A type specimen shows a typeface in all its styles. Specimen does the same for a theme.

See it in action on the [Hemingway Blocks demo](https://hemingway-blocks.andersnoren.se/): open “Styles” in the bottom corner and try its color and typography presets.

To try the developer tools as well, [try Specimen in your browser ↗](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/andersnoren/specimen/main/blueprints/blueprint.json). It opens a temporary WordPress site in Playground with Hemingway Blocks and Specimen, and you’re logged in as an administrator. Nothing is saved when you close the tab.

## Try every combination

https://github.com/user-attachments/assets/fe764e9e-aa8f-4fa4-88e8-c2967283e96b

- Styles, color presets and typography presets in a panel modeled on the Site Editor’s Styles screen, opened from the admin bar or a floating button.
- Combine them freely. The page reloads with each pick, built by WordPress itself, so templates, patterns and blocks all follow, exactly as if the combination were chosen in the Site Editor.
- Switching only affects the person who switches. The site’s own styles stay as they are.
- Your choice follows you across pages and visits.
- Works with child themes, on phones, with a keyboard and in right-to-left languages.

## Colors and contrast

![The color details, with contrast ratios and the palette](.wordpress-org/screenshot-3.jpg)

- The contrast of text, links, headings, buttons, captions and other color pairs for the current choice, checked against the accessibility guidelines (WCAG).
- A dot on color presets with low contrast, for users who can edit the theme.
- The palette, with each color’s name and value. Click a value to copy it, or a slug to copy its CSS variable.
- For users who can edit the theme, a pencil opens the colors in the Site Editor.

## Fonts and sizes

![The typography details, with the fonts in use and what they cost to load](.wordpress-org/screenshot-4.png)

- Each font with a sample, the weights and styles it loads, how many files that takes and how large they are.
- Fonts the styles don’t use, which WordPress loads anyway.
- The font sizes, with the range of fluid ones.
- For users who can edit the theme, a pencil opens the typography in the Site Editor.

## Developer tools

![The JSON viewer, showing a color preset’s file](.wordpress-org/screenshot-5.png)

- On local and development sites, users who can edit theme options get a Developer section in the switcher’s ⋮ menu.
- View the theme’s `theme.json`, each picked preset’s file and the merged JSON WordPress uses for the current choice, and open the files in your code editor.
- Check for issues WordPress doesn’t report, like files that aren’t valid JSON, presets that styles use but nothing defines, missing font files and presets with the same title.

See [Developer tools for theme authors](#developer-tools-for-theme-authors), or [try them in Playground ↗](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/andersnoren/specimen/main/blueprints/blueprint.json).

## For theme demo sites

![Visitors switching styles on the Oaknut demo](.wordpress-org/screenshot-6.png)

- Visitor mode lets everyone switch, so people can see a theme in all its styles before they install it.
- A visitor’s choice is kept in the page address, so it works behind page caches, and pages with a choice ask search engines not to index them.
- Open the switcher from a button of your own, add links to its menu (“Get this theme”), and link to any page in a given style. See [For developers](#for-developers).

## The settings screen

![The Specimen settings screen](.wordpress-org/screenshot-7.png)

Under Appearance › Specimen: which user roles can switch, visitor mode, whether visitors see the color and font details, and where the switcher opens.

## Requirements

WordPress 6.6 or later, PHP 7.4 or later, and a block theme with style variations (files in its `styles/` folder, or its parent’s).

## Installation

Install Specimen from the [WordPress.org plugin directory ↗](https://wordpress.org/plugins/specimen-style-switcher/): in your site’s admin, go to Plugins › Add Plugin and search for “Specimen”, then activate it. Open your site and choose “Styles” in the admin bar.

To run the development version, clone this repository into `wp-content/plugins/`, in a folder named after the plugin’s slug. There’s no build step.

```sh
git clone https://github.com/andersnoren/specimen.git specimen-style-switcher
```

## For developers

Filters, actions, template functions and JavaScript events for building your own buttons and links, changing which variations are offered, and fitting the switcher into a theme or a demo bar.

- [How a choice is applied](#how-a-choice-is-applied)
- [Filters](#filters)
- [Actions: your own content in the panel](#actions-your-own-content-in-the-panel)
- [Your own toggle button](#your-own-toggle-button)
- [Links to a page in a given style](#links-to-a-page-in-a-given-style)
- [Buttons that pick a style](#buttons-that-pick-a-style)
- [Reacting to the current choice](#reacting-to-the-current-choice)
- [JavaScript events](#javascript-events)
- [Settings in code](#settings-in-code)
- [Developer tools for theme authors](#developer-tools-for-theme-authors)

## How a choice is applied

The selection is three slugs, one per group: `style`, `color` and `typography`. An empty slug is the theme’s own styles. Slugs come from the variations’ titles, like `islands-in-the-stream`.

- Logged-in users in the roles chosen in the settings keep their choice in a cookie (`specimen`), per theme.
- Visitors, when visitor mode is on, carry it in the page address, `?specimen=style.color.typography` (empty parts allowed: `?specimen=.dark.`), and in their browser’s local storage.

The choice is merged into the theme’s theme.json data through `wp_theme_json_data_theme`, so the page is built exactly as if the variations were the theme’s own. Every pick reloads the page.

![Every page follows the choice, on the Spiekermann demo](.wordpress-org/screenshot-2.png)

## Filters

| Filter | Arguments | What it does |
|---|---|---|
| `specimen_can_switch` | `bool $can`, `int $user_id` | Whether a logged-in user can switch and save a choice. `$can` is whether they have one of the roles chosen in the settings. |
| `specimen_is_active` | `bool $active`, `string $type` | Turns the switcher off for a request, like on a checkout page; the page then shows the site’s own styles. `$type` is `saving` or `visitor`. Conditional tags like `is_page()` work. |
| `specimen_variations` | `array $variations`, `string $stylesheet` | Which variations the switcher offers, and in what order: by group (`style`, `color`, `typography`), keyed by slug, each with `title`, `data` and `file`. A variation left out can’t be picked, in the switcher or through an address. |
| `specimen_button_label` | `string $label` | The label of the button that opens the switcher (“Styles”), like “Try other styles” on a demo site. Also the panel’s title. |
| `specimen_show_floating_button` | `bool $show` | Whether the floating button shows. Return `false` when the switcher opens from a button of your own. |
| `specimen_menu_items` | `array $links` | The links in the switcher’s ⋮ menu, each with `label` and `url`, like “Get this theme” on a demo site. Copy link and Reset styles always come last. |
| `specimen_show_details` | `bool $show`, `string $type` | Whether the panel offers the details of the current colors and fonts. |
| `specimen_color_pairs_limit` | `int $limit` | How many color pairs the color details show (8). |
| `specimen_show_contrast_dots` | `bool $show` | Whether color and style tiles show a dot when their color pairs fall short of AA for text. On for users who can edit theme options. |
| `specimen_query_var` | `string $name` | The name of the `specimen` parameter. |
| `specimen_blocks_cache_limit` | `int $limit` | How many combinations have their block styles cached at a time (20). Beyond that, a combination’s block styles are built on each page view. |
| `specimen_show_developer_tools` | `bool $show` | Whether the ⋮ menu has the developer tools. On for users who can edit theme options, on local and development sites. |
| `specimen_editor` | `array $editor`, `string $file` | The code editor the developer tools open files in. See [below](#developer-tools-for-theme-authors). |

```php
// Offer only the dark color presets, and hide the switcher on the checkout page.
add_filter( 'specimen_variations', function ( $variations ) {
	$variations['color'] = array_filter(
		$variations['color'],
		fn( $variation ) => str_contains( strtolower( $variation['title'] ), 'dark' )
	);
	return $variations;
} );

add_filter( 'specimen_is_active', fn( $active ) => $active && ! is_page( 'checkout' ) );
```

## Actions: your own content in the panel

| Action | Arguments | Where |
|---|---|---|
| `specimen_panel_start` | `string $type`, `string $stylesheet` | Above the groups. |
| `specimen_panel_end` | `string $type`, `string $stylesheet` | Below the groups. |
| `specimen_before_group` | `string $group`, `array $variations`, `string $stylesheet` | Above a group’s heading. |
| `specimen_after_group` | `string $group`, `array $variations`, `string $stylesheet` | Right below a group’s tiles. |

Echo the HTML in your callback. It goes through `wp_kses_post()`, so it can hold what a post can (links, buttons, images, `data-` attributes) but not scripts, styles or forms, and it’s wrapped in `.specimen__extra`, which gives paragraphs spacing and links the accent color; a `specimen-button` class makes a button. Content is shown to everyone who gets the switcher, visitors included, so check `current_user_can()` for content that’s only for you.

```php
add_action( 'specimen_after_group', function ( $group ) {
	if ( 'color' === $group ) {
		echo '<p><a href="https://example.com/pro">More color presets in the Pro version</a></p>';
	}
} );
```

## Your own toggle button

`specimen_toggle( $args )` prints a button that opens and closes the switcher, like in a header or a demo bar, and nothing for people who can’t switch. `specimen_get_toggle( $args )` returns it.

| Argument | Default | |
|---|---|---|
| `label` | The button label (“Styles”) | The text. |
| `icon` | `true` | Whether to show the Styles icon. |
| `show_label` | `true` | Whether the text is visible; without it, it’s the button’s accessible name. |
| `class` | `wp-element-button` | Classes for the button, so it looks like your theme’s buttons. Your own classes replace it. |

```php
if ( function_exists( 'specimen_toggle' ) ) {
	specimen_toggle( array( 'class' => 'demo-bar__button' ) );
}
add_filter( 'specimen_show_floating_button', '__return_false' );
```

Any element with a `data-specimen-toggle` attribute works as a toggle too.

## Links to a page in a given style

`specimen_get_url( $selection, $url = '' )` returns an address that opens a page in the given variations, for anyone who gets the switcher. It takes slugs by group, and optionally the address to add them to (the home page by default). Slugs the theme doesn’t have are dropped. The result isn’t escaped.

```php
printf(
	'<a href="%s">See it in dark</a>',
	esc_url( specimen_get_url( array( 'color' => 'dark' ), get_permalink() ) )
);
```

For logged-in users whose choice is saved, the address applies to that page view only.

## Buttons that pick a style

Any element with a `data-specimen-pick` attribute picks when clicked, like the switcher’s own tiles:

```html
<button data-specimen-pick="color:dark">Dark</button>
<button data-specimen-pick="color:">The theme's own colors</button>
<button data-specimen-pick="reset">Reset</button>
```

Buttons get `aria-pressed="true"` when they match the current choice. Pick buttons need the switcher’s script, so they only work for people who get the switcher. On a link to `specimen_get_url()`, the address works without it.

## Reacting to the current choice

In CSS, with the classes on the body: `specimen-has-selection` when anything is picked, and `specimen-style-{slug}`, `specimen-color-{slug}` and `specimen-typography-{slug}` for each pick.

```css
.specimen-color-dark .site-logo { filter: invert(1); }
```

In PHP, with `specimen_get_selection()`: the slugs picked for the page view, keyed by group. All three are empty for people who don’t get the switcher.

## JavaScript events

All on `document`:

| Event | `detail` | When |
|---|---|---|
| `specimen:pick` | `{ group, slug, selection }` (`null` and `''` for Reset styles) | Before the page reloads with a new choice. |
| `specimen:open` | | When the panel opens, also when a page loads with it open. |
| `specimen:close` | | When the panel closes. |

```js
document.addEventListener( 'specimen:pick', ( event ) => {
	// The page reloads right away, so send it with sendBeacon().
	navigator.sendBeacon( '/stats', JSON.stringify( event.detail ) );
} );
```

## Settings in code

The settings are one option, `specimen_settings`, with `roles` (role slugs), `visitors` and `visitor_details` (true or false) and `placement` (`admin-bar` or `floating`). To set them in code, like on demo sites set up from a script, use WordPress’s own option filter, and give all four: a setting left out counts as empty, so without `roles`, no logged-in user can switch.

```php
add_filter( 'pre_option_specimen_settings', fn() => array(
	'roles'           => array( 'administrator' ),
	'visitors'        => true,
	'visitor_details' => true,
	'placement'       => 'floating',
) );
```

The settings page then shows those settings, and saving it doesn’t change them.

## Developer tools for theme authors

On local and development sites (by `wp_get_environment_type()`), users who can edit theme options get a Developer section in the switcher’s ⋮ menu:

- **View theme.json**, and the file of each picked preset, in a viewer with line numbers and syntax highlighting. Click a line number to mark it; “Open in Visual Studio Code” then opens the file at that line.
- **View merged JSON**: the theme.json data WordPress uses for the current choice, with a switch that hides WordPress’s defaults.
- **Check for issues**: files that aren’t valid JSON, colors, fonts, sizes and other presets that styles use but nothing defines (also theme.json’s, when a preset replaces the theme’s palette or fonts), missing font files, presets with the same title, and presets in a `colors` or `typography` folder that WordPress lists under Styles. Each issue opens its file at its line.

The editor is Visual Studio Code by default. To use another one, or to change the path when the site runs in a container:

```php
add_filter( 'specimen_editor', function ( $editor, $file ) {
	return array(
		'name' => 'PhpStorm',
		'url'  => 'phpstorm://open?file=' . rawurlencode( $file ),
		'line' => '&line=%d', // Added to the url for a marked line; ':%d' for VS Code and Cursor.
	);
}, 10, 2 );
```

An empty `url` hides the editor button.

## License

GPLv2 or later.
