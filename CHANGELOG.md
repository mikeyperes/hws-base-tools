# 13.83.2 - 2026-12-31

- Let an AI account open the Elementor editor while Elementor forms are protected. Templates and the site kit were hidden, the editor's requests were refused and page data read back empty, which showed “Your site doesn't have a default kit”.
- Keep a protected form's recipients, messages, webhooks and service settings out of what an AI account reads, and keep the saved values when it saves a page.
- Refuse template exports started from the template list or a direct link wherever exports are blocked.

# 13.83.1 - 2026-12-28

- Make “Names on this site” add the selected name to the box. The list stood outside the form, so selecting a name did nothing.
- Number the lines of the block rules box, and show the lines to look at first after a check.

# 13.83.0 - 2026-12-28

- Add a “Block rules” box to every AI role. It shows the rules in force as lines, such as `plugin: gravityforms`, and takes typed or pasted lines, notes starting with `#`, or a JSON rules file, which it turns into lines.
- Check the rules without saving. The answer lists what will be blocked in plain words, names each wrong line by its number, and warns about a plugin, table, content type or item this site does not have, with the nearest name.
- List the plugins, admin screens, content types, forms and tables of the site under the box. Selecting a name adds its line.
- Accept lines in uploaded files and in `wp hws ai apply` (`.txt`), next to JSON. Lines, pasted JSON, files and the server command share one check, version history and activity record. The server command prints the same warnings.
- Refuse an empty uploaded file, which would have removed every rule.
- Add the example as lines, `docs/ai-hipaa.txt`.

# 13.82.3 - 2026-12-28

- Scroll to the top of the green result box, so “✓ AI user created” is on screen. The page used to stop below that line.

# 13.82.2 - 2026-12-28

- Show the result of creating an AI user or an app key in green, starting with “✓ AI user created” or “✓ App key created”. It was amber like a warning although it had worked. Only a failed email of the sign-in details still shows as a warning, on its own line.

# 13.82.1 - 2026-12-28

- Put the username on a line of its own in the message for an assistant in a web browser, so no full stop looks like part of it.

# 13.82.0 - 2026-12-28

- Split the result of creating an AI user without an app key into two parts. “For you” has the steps, sign-in page, username and password, each with its own copy button. “For the AI” is a message that holds no password and never asks for one.
- Tell the assistant that the person has already signed in for it, which username to expect, when to stop, and to say first which menus it sees.
- Make the message with an app key say never to ask for the account's password.

# 13.81.1 - 2026-12-28

- Tell screen readers to remove an outer space, tab or line break from a new password, instead of calling it missing.

# 13.81.0 - 2026-12-28

- Show what a new AI user's password needs in a list that ticks while it is typed, pasted, filled in by a password manager or generated: 16 to 256 characters, a small letter, a capital letter, a number and a symbol. A space at the start or end, a tab or a line break adds a row while it is there. The site checks the same rules on save.
- Generate a password that always passes, without characters that look alike.
- Bundle Hexa WP Core 3.71.0 with its strong password module.

# 13.80.1 - 2026-12-28

- Send a neutral code for every role in the AI forms. A server firewall refuses a `role` field containing the word "administrator", so creating, restricting and changing users of AI Administrator failed on sites behind one. Saved roles and users are unchanged.
- Say what happened when the site's answer does not arrive: a request the server turned away, a server error or a lost connection, each with whether the change was saved.
- Keep a problem shown under a field in step with what is typed.

# 13.80.0 - 2026-12-28

- Replace the Enable AI access button with one on/off toggle. Off shows the toggle alone, locks every AI account and its app keys, refuses changes from the screen and the server, and deletes nothing. A site that already has AI roles counts as on.
- Restrict an existing user with an AI role, keep its earlier role on record, change its AI role and remove the restriction. The acting administrator and the last administrator can never be restricted.
- Choose a typical WordPress role such as Editor for a user without a restriction file. The matching AI role is made on first use.
- Create, list and delete app keys (WordPress application passwords) for AI users, with one message to copy to an AI assistant. A key follows the same role, file and permanent limits as a session. Where Wordfence or another setting blocks application passwords, no key is made and the section says why.
- Add `tests/ai-accounts.php`, which runs AI accounts and app keys through WordPress's own code in memory.

# 13.78.0 - 2026-12-23

- Redesign the AI tab in one column: first steps, compact role rows with plain-word abilities, field-level errors, the example file under the file field, a one-time password panel, readable limits, instructions and activity.
- Add six abilities to the permanent AI limits: WordPress updates, blocked file types, Rank Math .htaccess editing and role manager, and other people's two-factor sign-in and passkeys. Refuse the matching saves on direct requests, including Wordfence grace periods. An AI account can still set up its own two-factor sign-in.

# 13.77.2 - 2026-12-23

- Keep account registration, role definitions, administrator addresses and network administrators protected for every AI account. Block listed code, file and database tools and show installed matches on the AI tab.

# 13.77.1 - 2026-12-23

- Preserve the selected role’s full permissions and installed plugin grants. Enforce explicit denials and the mandatory AI account and file protections. Update the Administrator privacy example and standalone test instructions.

# 13.77.0 - 2026-12-23

- Add AI roles with versioned JSON restrictions, protected accounts, optional credential delivery, activity records and a downloadable privacy example.

# 13.75.9 - 2026-12-23

- Document the front-page refresh methods.

# 13.75.7 - 2026-12-17

- Suppress the listing search form on empty author, category and tag archives until a search or filter is active.

# 13.75.6 - 2026-12-16

- Refresh after scheduled publications within the same background request so the next cron interval does not delay the homepage.

# 13.75.5 - 2026-12-16

- Warm front-page variants after LiteSpeed delivers the cron purge and verify that a subsequent anonymous request hits the cache.

# 13.75.4 - 2026-12-16

- Refresh and warm the LiteSpeed front-page cache in the background after relevant Elementor Loop Grid post changes on opted-in sites.

# 13.75.2 - 2026-12-01

- Bundle Hexa WP Core 3.69.2 with working native host tab links and preserved AJAX tab switching.

# 13.75.1 - 2026-12-01

- Bundle Hexa WP Core 3.69.1, which keeps the dark sign-in card's title, spacing and links intact inside page-content templates.

# 13.75.0 - 2026-12-01

- Add the Dark branded login switch (off by default): the WordPress login screen and masked login become one dark card with the site logo, accent color and background, from Hexa WP Core 3.69.0.

# 13.74.33 - 2026-11-21

- Bundle Hexa WP Core 3.67.2 to restore the REST fields declared by managed field groups.

# 13.74.32 - 2026-11-21

- Keep the backup blocker on by default for first-time activation. Existing installs with no saved choice default to off.

# 13.74.9 - 2026-11-13

- Bundles Hexa WP Core 3.61.0 (schema structures registry, Person profile schema nodes).
- Plugin catalog points SFPF Person Profile Integration at its real main file, initialization.php.

# 13.74.7 - 2026-11-11

- Card image script renamed to card-image-sizer.js and versioned from the plugin version, so caches serve the 13.74.6 fix instead of the year-cached old script.

# 13.74.6 - 2026-11-11

- Card and hero image width now uses `hws_w` instead of `w`, which WordPress reserves for "week" and redirected image requests to the homepage, blanking card photos. Hexa WP Core 3.60.0 unchanged.

# 13.74.5 - 2026-11-10

- SETUP-001: default fresh permalinks, persist rewrites, configure SMTP2GO, direct missing Wordfence keys to supported registration. Includes 13.74.4 ACF guard and Hexa WP Core 3.60.0 unchanged.

# Changelog

## 13.74.2 - 2026-11-10

- Accept company founding years, year-months and full dates without ACF date-picker coercion. Validate calendar dates, preserve legacy full dates, and format page text without inventing missing parts. Bundles Hexa WP Core 3.60.0.

## 13.74.0 - 2026-11-08

- Add opt-in measured responsive hero delivery through hws-fi-hero, with source-bounded candidates up to 2560px and exact box-width sizes. Preserve card and avatar limits and legacy signatures.


## 13.73.0 - 2026-11-08

- Add optional 1–24 px reading-bar height and automatic light/dark background contrast colors on all site types. Existing design heights, fixed color, targeting and defaults remain unchanged. Bundles Hexa WP Core 3.59.1.

## 13.72.4 - 2026-11-08

- Encode masked-login redirect_to destinations so targets with multiple query parameters survive expired-link recovery and sign-in.


## 13.72.3 - 2026-11-08

- Redirect signed-out used or expired links to the masked login form with the destination preserved and a short expiration notice, avoiding the admin-ajax error handler.


## 13.72.2 - 2026-11-08

- Preserve validated same-site redirect_to destinations for logged-in, used, and expired one-click login links.


## 13.69.0
Scroll to top: new "Layered depth" style chosen in the feature settings. A shaded disc with an inner highlight and layered shadow, a ring that fills with the reader's scroll progress, a lift on hover and a press-in on click, plus a progress ring color setting (blank uses the Elementor accent global). The round button stays the default; reduced motion turns the motion off. The settings card shows a real sample of each style. Bundles Core 3.56.1.

## 13.68.0
Reading progress bar: the top bar now uses the highest possible stacking layer (z-index 2147483647, important) so sticky headers, Elementor sections, cookie banners and popups never cover it. Bundles Core 3.56.1.

## 13.67.0
Scroll to top: enabled-by-default accessible round button, Features settings, Elementor footer shortcode with duplicate suppression, inherited global colors, reduced motion and mobile visibility. Includes markup/CSS documentation and runtime unit tests. Bundles Core 3.56.1.

## 13.57.1
Fix stylesheet deduplication outside the_content and cached no-JavaScript forms. Validate signed config, add subscriber deletion/paging and disable CLI command, enrich notification metadata, and cover REST/admin-post/concurrent entry points. Bundles Core 3.50.1.

## 13.57.0
Newsletter signup collector, disabled by default, with Core 3.50.0 collection storage, admin counts/recent rows, safe CSV, notifications, protection and privacy hooks.

## 13.72.1 - 2026-11-08

- Bundle Hexa WP Core 3.59.1 with explicit avatar provider ownership.

## 13.74.1
- Bundle Hexa WP Core 3.60.0 with generic physical-size HTML PDF / print.
