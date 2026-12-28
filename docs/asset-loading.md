# Asset loading

## AI administration

Only an authorized administrator on `options-general.php?page=hws-core-tools&tab=ai`
loads the `hws-base-tools-ai` script and stylesheet from `assets/admin/ai.js`
and `assets/admin/ai.css`. Their addresses carry the file's time, so a cache
never pairs an old file with a new page. The dashboard's full-page navigation
guard loads them when switching from another tab. Core supplies the cards,
folds, toggles, notices and action buttons, and its strong password script
(`hexa-core-strong-password`), printed in the page before the AI script and only
on this tab. Visitors get no script or stylesheet.
Compare script and style handles on the homepage, a post, a regular page, another settings
tab and the AI tab. Only the last should include the AI handle.

Knowledge Base and FAQ rendering adds no script, stylesheet or global inline
style. The optional article trail reuses the breadcrumb markup. The settings
form uses existing Core controls only on Custom Post Types. Check the home
page, post, reference article, FAQ shortcode and admin tab with switches off
and on, comparing enqueues and rendered script and style IDs.

The rule for every HWS and Hexa plugin, and how HWS Base Tools follows it.

## Rule

- Admin CSS and JS load only in the admin (`admin_enqueue_scripts`, `admin_head`, `admin_footer`), and only on the screens that use them. Check `$_GET['page']`/`tab` or `get_current_screen()` before enqueuing or printing.
- Front-end CSS and JS load only on the front end (`wp_enqueue_scripts`, `wp_head`, `wp_footer`), and only where the feature is used: behind its on/off switch, and on the pages where its shortcode, widget class or template actually appears.
- A shortcode's styles print with its first output on the page (once), not in `wp_head` on every page.
- Nothing admin-only ever loads for visitors.
- Admin-wide is allowed only for things that act on every admin screen (the admin menu, admin bar, a cleanup that hides another plugin's UI everywhere).

## How Base Tools scopes each asset

- Dashboard CSS and script: Base Tools' settings page only (`DashboardAssets`, `LegacyEventBridge`); editor and media scripts only on the tabs that need them.
- Website Settings colour-coding CSS and company/founder card scripts: the Website Settings screen only.
- Featured image requirement script: post editors of required post types only.
- Native field script and media library (Hexa WP Core, sites without ACF): post, user and term edit screens only.
- Rank Math Content AI cleanup and Comments menu style: every admin screen (they hide or mark admin-wide UI).
- Reading progress bar: the front end, behind its switch and its own page scope setting (posts, or the entire site).
- Brand colour variables and font smoothing: every front-end page while on (site-wide styling by design).
- Breadcrumbs CSS, script and bar template: the front end only, only while the Breadcrumbs switch is on and the current page is not hidden by its settings.
- 404 page CSS (`404-<design>.css`) and its colour variables: the front end only, only while the 404 Page switch is on and only on a missing page.
- Team grid CSS: with the first `[hws_team_members]` on a page.
- Auto load-more script: only when the page's Elementor output carries `hws-auto-load-more` or `smpi-auto-load-more`.
- Brand template and page layout CSS: only on pages using a brand template or a chosen layout style.
- View As user picker and banner: signed-in staff while the toolbar is showing or a view-as session is active.

## How to check

List the plugin's assets on a page and compare before and after a change:

```sh
curl -s "https://<site>/?nocache=1" | grep -oE '(href|src)="[^"]*(hws-base-tools|hexa-wordpress-plugin-core)[^"]*"|<(style|script)[^>]*id="[^"]*(hws|hexa|hpc)[^"]*"'
```

Check at least the home page, an article, an archive that uses the feature, and for the admin a Base Tools tab plus Dashboard and Posts (signed in, with the browser's cookie). An asset that appears where its feature is not used is a bug.

## Page collections

Page Collections adds no CSS, JavaScript or front-end markup on the homepage, articles, collection loops or admin screens. Native WordPress taxonomy controls provide the admin interface.

## People directory rows

People search and pagination emit Core search CSS/JavaScript only with the opted-in shortcode. SMP row CSS is emitted with the first styled row per block; `style="none"` omits SMP CSS. No new assets are loaded on home pages, articles or admin tabs without these shortcodes; existing assets remain unchanged.

## People chips and team paging

Opt-in controls reuse Core SearchBox inline assets only at rendered search forms. Chip decoration is scoped to `.hls` and omitted with `none`. Team cards retain their shortcode-scoped styles; no new global files are enqueued. Home, ordinary article and unrelated admin screens gain no assets.

## AJAX Navigation

Off: no navigation assets on the homepage, article, feature page or admin tab. On: public eligible homepage, article and feature pages load exactly `assets/ajax-navigation/navigation.js` and local Turbo `assets/ajax-navigation/vendor/turbo.js`, plus a small settings object. No CSS is added. Excluded requests, logged-in visitors and pages blocked by competing podcast-player navigation load neither. The admin tab loads existing Core UI components and one tab-local save handler, never Turbo. Script exclusions needed for LiteSpeed are in [AJAX Navigation](ajax-navigation.md).

## Form protection

Off by default. A protected form render enqueues only assets/form-protection/protection.js; pages without a supported form get no asset. No frontend CSS. Turnstile adds its provider script only when configured and a protected form renders. Form protection admin UI uses Core assets only when its tab opens. The protection script is excluded from LiteSpeed combine/delay/defer while enabled, so challenges are ready for native form submission.

## AJAX navigation 13.48.0
No new asset handles. Home, article and feature pages load the same Turbo/navigation pair only when eligible navigation is enabled; admin AJAX Navigation retains its existing settings assets. The adapter now morphs public bodies with connected permanent nodes and lets Turbo own safe GET forms. POST/admin exclusions are unchanged.

## Display Conditions

No frontend or editor assets added. Core admin UI assets load only when the Display Conditions tab renders.


## Form protection independent checks (13.53.0)

Before: `hws-form-protection` on enabled forms and the Turnstile SDK when configured; no protection assets on ordinary pages or the admin. After: `hws-form-protection` only when an actual protected form needs a signed token or selected bot provider. Honeypot/header-only forms load no JavaScript. The script loads exactly the selected provider SDK (Turnstile explicit-render API or reCAPTCHA v3 API), once, and only from actual form markup. Home and article pages without forms still load no protection assets; the Form protection admin tab uses its scoped inline save handler and Core UI assets, never provider SDKs. A form on a home/article page follows the same per-form rule.

13.53.1 registers the protection script before Elementor replays cached document handles without enqueueing it globally. Protected form widgets render dynamically; settings saves clear Elementor markup through its public API. This fixes a reproduced second-load failure where cached fields appeared without any protection script.

## Featured image orientation (13.54.0)

`hws-featured-image-orientation` (about 1 KB of CSS) loads only on the front page and on single pages whose content type switch is on, and never in the admin. Its rules only touch elements carrying `hws-fi-hero`, so pages without a tagged hero are unchanged. The settings tab prints the same CSS inline for its samples. Check: home page and an article list it; a category archive, a plain page with its switch off and every other admin screen do not.

## Newsletter collector
Disabled: no newsletter frontend assets. Enabled: newsletter.js is enqueued only by a rendered shortcode.
No newsletter assets on the homepage or an ordinary article without the shortcode.
No CSS for none; selected simple/rounded CSS is queued once per WordPress handle and printed in the head or footer.
Discarded indexer expansions leave the WordPress style handle queued for visible output.
Admin: only the Newsletter tab prints a disabled form preview and its selected CSS; no frontend script.
Turnstile script loads only when the shortcode has an inherited Turnstile widget.

## Editorial surfaces
No styles or scripts are enqueued by EditorialSurfaces or TermMetadata. Explicit shortcodes render unstyled markup only. Admin form uses existing WordPress controls on the SEO tab.

## Static card image delivery (13.75.3)

Before this release, Elementor Loop Grid, Loop Carousel, Posts and Archive
Posts could enqueue `hws-card-image-delivery` to resolve each card photo.
Card lists now declare static WebP candidates in their HTML and enqueue no
asset. The existing script is scoped to pages with an explicitly tagged hero.
The change introduces no CSS or admin assets.

## Scroll to top

Before 13.67.0 this feature contributed no assets. After 13.67.0:

- Homepage, article and any other public page, feature on: one inline `hws-scroll-to-top-css` and one inline `hws-scroll-to-top-js`, with the automatic footer button.
- Page using `[hws_scroll_to_top]`, feature on: the same two inline assets with its first shortcode output; the automatic fallback contributes nothing.
- Any public page, feature off: no button, CSS or JavaScript from this feature.
- Features admin tab: the same CSS is included only inside the card preview; Core color controls use their established admin assets. No frontend behavior script runs.
- Other admin screens: no Scroll to top assets.

13.69.0 (Layered depth style) adds no assets: its rules and ring script live in the same two inline assets, and the ring SVG is printed only for that style.

The guard is `ScrollToTop::shortcode()` (admin, enabled and one-render checks); `automatic()` shares it at the end of `wp_footer`. This is the source loading contract, not evidence of a site installation. [Markup and design CSS](scroll-to-top.md).


## Reading progress height and contrast (13.73.0)

Before and after: the homepage, an article and any selected public page load the same inline reading-progress CSS and script only when enabled and in scope. Pages outside scope load neither. The Features admin card retains its inline preview CSS and existing settings script with Core color controls; other admin pages load none. No external asset or additional scroll listener is introduced. Background detection exits immediately unless the optional adaptive setting is enabled.

## Measured hero delivery

The existing `hws-card-image-delivery` script also loads when an Elementor widget explicitly carries `hws-fi-hero`, including cached widget markup. It measures that image for responsive delivery; it adds no CSS. Pages without a tagged hero do not load it.

## Dark branded login

Before 13.75.0 this feature did not exist. After 13.75.0:

- Login screen (wp-login.php or the masked address), feature on: one inline `hexa-login-screen-css` style in the login head; no script.
- Login screen, feature off: nothing from this feature.
- Homepage, articles and every other public page: nothing from this feature, on or off.
- Features admin tab: the same stylesheet is included only inside the card sample; Core color controls use their established admin assets.
- Other admin screens: nothing.

The guard is `DarkBrandedLogin::register()`, which adds the `login_*` hooks only while the switch is on.
