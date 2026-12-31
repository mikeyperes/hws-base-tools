# HWS Base Tools

Shared WordPress site configuration, administration, and operational tooling for Hexa-managed websites.

> Feature base for HWS Skills. Read before building on this plugin; use or
> extend these features instead of rebuilding them.

**Purpose:** site-wide building blocks for Hexa-managed sites: brand assets, site values, team and testimonial content, reading progress, footer text and admin cleanup. **Admin:** WP Admin → Settings → Hexa Web Systems - Website Base Tool (`options-general.php?page=hws-core-tools`); feature switches are on its Features tab, each stored as an option of the same name. **Optional integration:** Elementor.

## Design examples and styling

[Knowledge Base and FAQ markup](docs/knowledge.md) · [Asset loading](docs/asset-loading.md)

## Features

### AI roles, restrictions and accounts

- **Does** — Administrators switch AI access on or off, create AI users, restrict existing users, give them app keys and manage AI roles with their block rules, typed as lines or sent as a file. The activity panel records the last 250 events with the actor, time and relevant identifiers. The mail event records the destination only.
- **Switch** — Settings → Hexa Web Systems - Website Base Tool → AI → AI access on this site (`hws_base_tools_ai_enabled`, `1` or `0`). A site that never saved it counts as on when it has AI roles. Definitions are in `hws_base_tools_ai_roles` and earlier roles of restricted users in `hws_base_tools_ai_users`. Only accounts assigned an AI role are affected.
- **Use** — Open a role under “AI roles” and type under “Block rules”. The HIPAA example comes [as lines](docs/ai-hipaa.txt) and [as JSON](docs/ai-hipaa.json). This is a starting point, not a compliance guarantee.
- **Style** — `assets/admin/ai.css`, scoped to `#hws-ai`, adds spacing, focus and the role row to Hexa WP Core's cards, folds, fields, notices and buttons.
- **Code** — [AI module](src/AI/AiModule.php), [on/off switch](src/AI/SiteSwitch.php), [restricted users](src/AI/RestrictedUsers.php), [role codes in the forms](src/AI/RoleChoice.php), [what became of a change](src/AI/Outcome.php), [password rules](src/AI/AccountPassword.php), [app keys](src/AI/AppKeys.php), [message for the assistant](src/AI/Handover.php), [permanent limits](src/AI/Access.php), [Elementor forms](src/AI/ElementorForms.php), [policy validator](src/AI/Policy.php), [rules as lines](src/AI/RuleText.php), [rules box](src/AI/RuleBox.php), [names on the site](src/AI/SiteReport.php), [tab](src/AI/AiTab.php), [role row](src/AI/RoleView.php), [plain wording](src/AI/Abilities.php) and [asset rules](docs/asset-loading.md).

The tab is one column. While AI access is off it shows the toggle and one line. While it is on, the steps, the restricted users, the two user forms, the roles, the role form, the permanent limits, the instructions and the activity follow. A role row shows its name, starting role, number of users and where its rules came from. Opening it shows what the role can and cannot do in plain words, the block rules with who saved them and when, the box to change them, exact ability names, editing, earlier versions with restore, and deletion.

#### What the forms send and what the screen says

Every form sends a role as a code worked out from its identifier (`RoleChoice::code()`), because server firewalls refuse a `role` field that contains the word "administrator". Codes exist only in the forms: saved roles, users and server commands keep the identifiers. A code the site does not know is refused with a request to reload the page.

The rules box sends its text as a small text file (`rules.txt` in the `policy` field), the way an uploaded rules file arrives. Firewalls read form fields and can refuse words that rules contain, such as "administrator", and a file part is not a form field.

When the answer does not come from this plugin, the screen says why above the button. An answer code from 400 to 499 means the request was turned away and nothing was saved. After a server error, an unreadable answer or a lost connection, the screen asks the site (`hws_base_tools_ai_outcome`) and says whether the change was saved, was not saved, is still running, or could not be checked. Each change carries a random number that its activity entries keep for this question.

A problem shown under a field follows what is typed and goes away once the value is right.

#### Permanent limits

These apply to every AI account, with or without block rules. A rule cannot lift them. `Access::FLOOR` is the one list of abilities. `Requests` and `Content` refuse the matching saves on direct requests.

| Area | An AI account can never |
| --- | --- |
| AI roles | open the AI section or change a role or its block rules |
| Users | create, edit, promote, remove or delete anyone, or change its own role |
| Sign-in | create application passwords, or change another person's two-factor sign-in or passkeys, including resetting or ending their grace period in Wordfence |
| Plugins and themes | install, update, delete or edit the files of one |
| Server files | edit files, including `.htaccess` through Rank Math (`rank_math_edit_htaccess`), or upload blocked file types (`unfiltered_upload`) |
| WordPress | update it (`update_core`) or change its automatic updates |
| Protected settings | change registration, the default role, administrator email addresses, role definitions or Rank Math's role manager (`rank_math_role_manager`) |
| Networks | act as a network administrator |
| Listed plugins | open, use, activate or deactivate plugins that run code, edit files or replace the database |

An AI account can still set up two-factor sign-in for itself (`wf2fa_activate_2fa_self`). `wf2fa_activate_2fa_others` and `wfls_manage_passkey_others` are never available. Other settings follow the role and its block rules, including the site's general two-factor settings (`wf2fa_manage_settings`), which a rule can deny.

#### Switch AI access on and off

The toggle saves at once. Switching off asks first when restricted users exist. While off, every AI account is locked: no sign-in, no app key and no abilities, including open sessions. Roles, files, versions, users, keys and activity stay, and switching on restores them. Every change is refused while off, including `wp hws ai apply` with or without `--dry-run`. `wp hws ai read` and `wp hws ai report` keep working. Each switch is recorded.

Switching on creates **AI Administrator** (`hws_ai_administrator`) when it is missing. This dedicated role follows the enabled capabilities of this site's Administrator, including future changes, minus the permanent limits and its block rules. Its base is fixed and its rules must add no abilities. Switching on again preserves its policy and history. Installation alone creates no roles or accounts. The AI user creation form assigns only the selected AI role. Additional active assignments lock an AI Administrator account. Existing custom roles retain their bases and version 1 grants.

#### Typical roles

Every role choice offers the site's ordinary WordPress roles first. Choosing one, such as Editor, needs no rules. It creates the matching AI role on first use (`hws_ai_editor`, named “AI Editor”), which follows that role's enabled capabilities minus the permanent limits. Later it can take block rules like any other AI role.

#### Restrict an existing user

Type a username or email address and choose what the user may do. The account keeps only the AI role. Its earlier roles and direct abilities are kept in `hws_base_tools_ai_users`, which no AI account can read or change. The limits apply at once, including to open sessions. The acting administrator, the last administrator and network administrators are refused, checked inside the site's save lock.

**Restricted users** lists every account with an AI role, its block rules and its app keys. An administrator can change its role, create or delete app keys, and remove the restriction. Removing it deletes the app keys made here, ends every session and then returns the earlier roles and abilities. With none on record the form asks for a role. Changing the role on another WordPress screen also deletes the keys and the record.

#### App keys

An app key is a WordPress application password marked with the AI section's own identifier. WordPress stores a scrambled copy, so the key is shown once, inside a message to copy to the assistant: the site address, username, key, how to connect, and what the role in force can and cannot do. The message never asks for the account's password. Hidden items are counted, never named. WordPress emails the user that a key was made, without the key.

- A key signs in REST requests only. It never works on the sign-in page, on ordinary pages or for XML-RPC.
- The role, its block rules, the permanent limits and the restricted plugins apply exactly as in a session. The early checks run again once WordPress has confirmed the key. A browser session without its REST nonce is still refused.
- AI accounts cannot create, list or delete keys. Application passwords a user had before are refused while it is restricted, and a key made here is refused for an account without an AI role.
- Where Wordfence, another plugin or a missing https address blocks application passwords, the section says so and makes no key. `AppKeys::blocked()` is the one place that decides it.

#### How to create an AI role

Open “Create an AI role”. Choose a unique name (1–80 bytes), a starting role and an optional rules file (`.json` or `.txt`). The example file can be downloaded under the file field, and every problem in a file is listed there, one per line. Save, open the role, type its block rules and read what it can and cannot do, then create a dedicated account. Uploading a file replaces every rule. Editing the name or starting role without a file keeps the rules. Restore copies an earlier policy into a new revision and preserves the current name and starting role. Give its users another role or remove their restriction before deleting a role. Deleting it removes its history.

Review the installed tools listed under “What no AI role can ever do” before assigning a role. The list includes inactive plugins. All AI accounts are blocked from their screens, actions, REST routes and dedicated permissions. A file cannot make an exception. Trusted developers can extend the list with hws_base_tools_ai_restricted_plugins. Review unlisted tools separately. Only allow plugin activation when appropriate, since disabling a security plugin can remove its protections.

General Settings can save ordinary changes. WordPress ignores protected fields in that form and rejects direct requests to change them. The permanent write limits protect users_can_register, default_role, admin_email, new_admin_email, role definitions ending in user_roles and multisite registration, site administrators and the three `auto_update_core_*` choices. The file still controls which settings an account can read.

The starting role supplies all its enabled capabilities, including site-specific plugin permissions. Grants add existing site capabilities. For example, add manage_options and edit_theme_options to Editor to allow settings and navigation. To block activation and deactivation, deny activate_plugins. Denials, protected resources and permanent limits win. When HWS Base Tools is inactive, WordPress retains account records and assignment keys but supplies no AI role privileges. Reactivation restores the definitions. Use dedicated accounts with no additional roles, direct privileges or network super administrator access.

#### How to write block rules

Open the role and use the box under “Block rules”. It shows the rules in force and holds all of them: removing a line removes that rule. Write one rule on each line as a kind, a colon and a name. Kinds are read in any case.

```text
# Form entries stay private
plugin: gravityforms
table: wp_gf_entry
screen: export.php
form: gravity:*
setting: wp_mail_smtp
exports: blocked
```

| Line | JSON field | Blocks |
| --- | --- | --- |
| `plugin: gravityforms` | `plugins` | the plugin's menu, direct address, data and its on/off switch |
| `table: wp_gf_entry` | `tables` | database queries that name the table |
| `screen: export.php`, `menu: gf_*` | `screens`, `menus` | an admin screen, in the menu and by address |
| `content type: patient` | `post_types` | a whole content type |
| `item: 12` | `post_ids` | one item and everything under it |
| `form: gravity:*` | `forms` | forms and their entries |
| `people: emails` | `user_data` | details about people (`list`, `emails` or `personal`) |
| `setting: blogdescription` | `options` | reading and changing a setting |
| `data address: /wp/v2/comments` | `rest` | a REST path and everything below it |
| `background action: get-comments` | `ajax` | an AJAX or admin-post action |
| `exports: blocked` | `exports` | every bulk export (`allowed` states the default) |
| `file editing: blocked` | `file_editing` | nothing extra, since it is always blocked |
| `remove ability: activate_plugins` | `deny` | an ability |
| `add ability: manage_options` | `grant` | nothing: it adds an ability to a custom role |

A line starting with `#` is a note. Notes, empty lines and the order are kept with each version and come back on restore. Notes are never shown to an AI account. The JSON field name also works as the kind (`plugins: gravityforms`).

**Check rules** saves nothing. It lists what will be blocked in plain words and names each wrong line by its number. It warns when a plugin, table, content type or item is not on the site, with the nearest name if there is one. Such a rule is kept, because it starts to work once the name exists. **Save rules** runs the same check and applies the rules at once to every AI user with the role, including open sessions and app keys. Saving a box without rules asks first. The numbers beside the box are the line numbers the messages use.

“Names on this site” under the box lists the plugins, admin screens, content types, forms and tables found here. Selecting one adds or removes its line.

Text starting with `{` is read as JSON, in the box, in a `.txt` or `.json` upload and on the server. `RuleText` turns lines into the JSON fields and back, and `Policy::check()` is the one check for every rule. Only typed text is stored next to its rules. For a JSON file the lines are written from the rules.

#### Rules as a JSON file

A `.txt` file holds the lines above. For JSON, save one UTF-8 JSON object as a simple name ending in .json (letters, digits, underscores and hyphens). Maximum 65,536 bytes. No duplicate keys, comments, backslashes, escapes, angle brackets, code, nulls, nested objects or extra fields. Only version is required. Missing lists are empty. Lists contain at most 256 unique values, each string at most 160 bytes. An invalid document changes nothing. WordPress keeps validated data and revisions in the database. Files are never evaluated or placed in the media library.

version is the integer 1. grant and deny are arrays of capability names. Use the current grant list on the AI tab. Capability names come from roles registered on this site. A removed capability stops granting access. Unknown grants and mandatory prohibitions are refused. deny and options use exact names made of ASCII letters, digits, underscores and hyphens. options blocks reads and updates of the named settings. ajax blocks AJAX and admin-post actions. Use letters, digits, underscores and hyphens.

screens and menus accept admin PHP basenames or page slugs (including slash-separated plugin paths with an optional .php ending). In screens, menus and ajax, an exact name matches only itself. A single trailing asterisk matches any name starting with the preceding characters, including the start itself. For example, `gf_*` matches `gf_entries` and `gf_export`. A bare or embedded asterisk is invalid. Both hide links and refuse direct requests. post_types uses lowercase letters, digits, underscores or hyphens, at most 20 characters. post_ids contains positive integer IDs. Children such as revisions inherit protection. rest uses slash-prefixed paths without a trailing slash, query or /wp-json prefix. Each segment uses letters, digits, underscores or hyphens. A path covers its descendants.

**plugins** lists plugin folders (a standalone plugin uses its filename without .php). Each role adds to the permanent list. WordPress blocks switching these plugins individually, in bulk and by REST, including network membership changes. The guards inspect registered menu, screen, AJAX, admin-post and REST handler files, registered post types, dedicated menu and content capabilities and plugin name families. WordPress has no universal registry of capability owners. Shared abilities such as manage_options stay available elsewhere. A shared controller, indirect callback, unusual alias or code outside the registered paths can escape attribution. Review each plugin and supplement the file with deny, menus, screens, post_types, ajax, rest, options and tables as needed. Check for name collisions when a folder has a generic name.

**tables** lists exact physical names with the installation prefix, up to 64 bytes. The WordPress query filter refuses SQL naming one while the current account holds that role. Matching is case-insensitive and includes reads, writes, joins, quoted and database-qualified names. Literal text and comments containing the same identifier can also trigger a refusal. Restricting a core table can break whole screens. This guard cannot see earlier queries before WordPress identifies the account, raw connections bypassing wpdb, cached data, indirect references through views or routines, or jobs without the signed-in user. Table restrictions also close bulk export.

forms uses provider:key. Choose gravity, cf7, elementor, wpforms or core. Use an internal form or widget ID (letters, digits, underscores or hyphens) or * for every form. A protected form closes that provider’s shared entry managers, add-ons and exports when they cannot isolate it safely. user_data accepts list, emails and personal. Any one closes shared directories, profiles, author details and comments together. exports is a boolean, default false. Any hidden records also close bulk export. file_editing is always true and cannot be disabled.

#### Elementor forms rule

A `form: elementor:*` or `form: elementor:<widget ID>` rule protects form entries and each protected form's action settings, not the pages that hold the forms.

- **Open:** the Elementor editor, the site kit, templates, headers, footers, and loading and saving pages.
- **Refused:** form submissions, their screens and exports, the form panel's outside-service lookups, and template exports.
- **Held back:** a protected form's actions after submit, recipients, subjects, messages, sender addresses, redirect, webhooks and outside-service settings are removed from page data an AI account reads. A save keeps the stored values and ignores values the AI account sends, so it cannot change where entries go. A new or copied form has no such settings until an administrator adds them. Elementor's global recipient defaults then apply.
- **Cache:** an AI account's requests never store Elementor's element cache, because protected forms render blank for it.

The protection is in [ElementorForms](src/AI/ElementorForms.php) and `Requests::editor()`.

Start the example from Administrator. General Settings, Menus and unrelated plugin settings stay available. The example blocks sensitive forms and entries, personal data, exports and the named resources. It also blocks the all-options listing while allowing authorized settings saves. Replace sample patient types and add actual post IDs, private options and site-specific paths. Review every custom data source and public page with your privacy officer before use. This HIPAA example is a starting point, not a compliance guarantee. Public content, direct file URLs, database access and third-party code that bypasses WordPress permission checks need independent controls.

#### Send and inspect restrictions from the server

Supply a site administrator with `--user` for every command. Select one site per invocation with the WordPress path and, on a network, `--url`. The role must already exist. These commands are available before any AI account exists.

```bash
wp hws ai report --user="$admin" > inventory.json
# Review inventory.json and save only the intended denials as rules.json, or write them as lines in rules.txt.
role=hws_ai_administrator
revision=$(wp hws ai read "$role" --revision --user="$admin")
wp hws ai apply "$role" rules.json --dry-run --revision="$revision" --user="$admin"
wp hws ai apply "$role" rules.json --revision="$revision" --user="$admin"
wp hws ai read "$role" --user="$admin" > saved.json
```

Run the report with standard WP-CLI and active plugins. It starts an admin-aware CLI process with the same site and administrator and collects the menus after initialization. Avoid the separate `--context=admin` flag, which can load menus before plugin setup finishes. A hosting wrapper that skips plugins will not register these commands.

The report is a **deny list of candidates**. Applying it unchanged can close the entire dashboard. It lists installed plugins, menu targets visible in the selected admin context, content types, known form identifiers, site-prefixed tables and enabled role abilities. It reads form definitions, never submissions. Other form builders, unregistered dashboards, nonstandard table prefixes and capabilities generated only at request time require separate review. Unsupported names are reported on stderr. Large inventories split into valid documents. Use `--page=2` and later pages to review all names, then combine the selected restrictions into one file. Each upload replaces the previous document.

`apply` takes a `.json` file or a `.txt` file with lines. An empty file is refused. Dry runs validate the role, file and optional revision without writing history or activity. Names the site does not have are reported on stderr and do not stop a save. A save uses the screen's site lock, parser, revision history and Core activity record. Readback returns policy JSON. Use `--revision` to obtain the revision alone. Errors return a nonzero exit status. For a fleet, prepare a different reviewed file per site. For example, use a tab-separated list of WordPress roots, administrator IDs and absolute file paths.

```bash
while IFS=$'\t' read -r root admin file; do
    args=(--path="$root" --user="$admin")
    revision=$(wp hws ai read hws_ai_administrator --revision "${args[@]}") || continue
    wp hws ai apply hws_ai_administrator "$file" --dry-run --revision="$revision" "${args[@]}" &&
    wp hws ai apply hws_ai_administrator "$file" --revision="$revision" "${args[@]}" &&
    wp hws ai read hws_ai_administrator "${args[@]}"
done < sites.tsv
```

#### How to create an AI user

Choose a typical role or an AI role, enter a unique username and account email, then generate a password or type one. The list under the field ticks each rule as it is met: 16 to 256 characters, a small letter, a capital letter, a number and a symbol. A space at the start or end, a tab or a line break adds a row until it is gone. `AccountPassword` holds the values and words, and Hexa WP Core's strong password module checks them on the page and again on save. Leave email off unless the recipient and mail system are approved. The optional recipient starts at the site administrator address and can be changed. Email carries the password in plain text and other mail systems may retain it. Leave the app key switched on to get the first key with the account. Copy what is shown after success before dismissing it or leaving. If delivery fails the account still exists. Use WordPress password reset if needed.

The page scrolls to the result, a green box that starts with “✓ AI user created”, or “✓ App key created” for a new key. If the optional email failed, only that line is a warning. With an app key, the result is one message for the assistant. Without one, it has two parts:

- **For you** has the steps, the sign-in page, the username and the password, each with its own copy button. The person signs in, in a separate Chrome profile kept for the AI, because an assistant in the usual profile may be using the person's own administrator sign-in.
- **For the AI** is a message without the password. It gives the site and its dashboard address, says that the person has already signed in and which username the top right should show, and lists what the role can and cannot do. The assistant first says which menus it sees. It must stop when it is signed out, sees another account, cannot work in the person's browser or is refused something, and must ask before it publishes, deletes or changes anything visitors can see. When the role's rules hide account names, the message says that only “Log out” is shown there.

`Handover` writes both messages on the site. The password never comes back from the site: the page puts it in the first part from the form itself.

#### Complete version 1 example

Choose Administrator and upload this complete example, or paste it into the box. The same rules as lines are in [ai-hipaa.txt](docs/ai-hipaa.txt). To grant a custom capability, copy its exact name from the list on the AI tab. The inspector shows the resulting abilities. The policy applies to the starting role dynamically, including future plugin capabilities. Recheck the role when installing plugins. WordPress and site code can still refuse individual operations.

```json
{
  "version": 1,
  "grant": [],
  "deny": [
    "export",
    "import",
    "list_users",
    "moderate_comments",
    "read_private_posts",
    "read_private_pages",
    "edit_private_posts",
    "edit_private_pages",
    "delete_private_posts",
    "delete_private_pages"
  ],
  "plugins": [
    "gravityforms",
    "wpforms"
  ],
  "tables": [
    "wp_gf_entry",
    "wp_gf_entry_meta"
  ],
  "screens": [
    "users.php",
    "tools.php",
    "export.php",
    "edit-comments.php",
    "profile.php",
    "user-edit.php",
    "export-personal-data.php",
    "erase-personal-data.php",
    "patient-*"
  ],
  "menus": [
    "gf_edit_forms",
    "wpcf7",
    "wpforms-overview",
    "e-form-submissions",
    "flamingo_inbound",
    "wpforms-entries",
    "gf_entries",
    "gf_export",
    "gf_*"
  ],
  "post_types": [
    "patient",
    "patient_record",
    "medical_record",
    "flamingo_inbound",
    "flamingo_contact",
    "wpforms",
    "wpcf7_contact_form",
    "attachment"
  ],
  "post_ids": [],
  "forms": [
    "gravity:*",
    "cf7:*",
    "elementor:*",
    "wpforms:*",
    "core:*"
  ],
  "user_data": [
    "list",
    "emails",
    "personal"
  ],
  "options": [
    "admin_email",
    "new_admin_email",
    "users_can_register",
    "default_role"
  ],
  "rest": [
    "/wp/v2/users",
    "/wp/v2/settings",
    "/wp/v2/comments",
    "/wp/v2/media",
    "/wp/v2/search"
  ],
  "ajax": [
    "export-personal-data",
    "wp-privacy-export-personal-data",
    "get-comments",
    "query-attachments",
    "autocomplete-user",
    "get-users",
    "wp-privacy-erase-personal-data",
    "gform_*"
  ],
  "exports": true,
  "file_editing": true
}
```

#### Extend the permanent plugin list

See [the maintained list](src/AI/RestrictedPlugins.php). Its controls apply to every AI account. Add entries through trusted plugin code before plugins_loaded priority 21. Use a plugin directory slug, exact dedicated capability names, optional post types and request fields, and screen, AJAX or REST prefixes. The slug itself is also a prefix. A prefix matches a complete name or a family separated by a dash, underscore, slash or dot. Leave the leading slash off REST namespaces. Shared WordPress permissions such as manage_options must stay out of caps. Use filters for plugin-specific capability-name filters if provided. Additions to an existing entry preserve all its built-in limits.

```php
add_filter('hws_base_tools_ai_restricted_plugins', static function (array $tools): array {
    $tools['example-code-editor'] = [
        'screens' => ['example-editor'],
        'caps'    => ['manage_example_code'],
        'ajax'    => ['example_code'],
        'rest'    => ['example-editor/v1'],
        'fields'  => ['example_editor_action'],
        'types'   => ['example_script'],
        'filters' => ['example_editor_required_capability'],
    ];
    return $tools;
});
```

Review each installed plugin and version for additional names, actions and custom endpoints. This list protects recognized integrations. It cannot detect every plugin that can run code.

#### Developer restrictions

Add PHP only in trusted, reviewed site code. Register these filters to return true to deny access. Preserve earlier denials. A false return leaves the built-in rules in effect.

- `hws_base_tools_ai_deny_capability` receives the denial flag, requested capability, arguments, target user ID and normalized policy.
- `hws_base_tools_ai_hide_post` receives the denial flag, post ID and normalized policy.
- `hws_base_tools_ai_deny_request` receives the denial flag, channel (`admin`, `rest` or `ajax`), screen basename, REST path or action, and normalized policy.

```php
// Deny publication while still allowing draft edits.
add_filter('hws_base_tools_ai_deny_capability', static function ($deny, $capability) {
    return $deny || $capability === 'publish_posts';
}, 10, 2);

// Treat the site's confidential content type as private to people.
add_filter('hws_base_tools_ai_hide_post', static function ($deny, $postId) {
    return $deny || get_post_type($postId) === 'confidential';
}, 10, 2);

// Keep AI accounts out of the tag editor.
add_filter('hws_base_tools_ai_deny_request', static function ($deny, $channel, $target) {
    return $deny || ($channel === 'admin' && $target === 'edit-tags.php');
}, 10, 3);
```

Keep callbacks independent of the same permission or metadata lookup they filter. Test with synthetic data on a dedicated account. Review the table rules and protect every document store, cache and public endpoint separately. WordPress APIs such as `get_userdata()`, `get_post()` or a form vendor's raw data API do not all check capabilities. The module controls permission-checked access and supported WordPress request paths. It cannot sandbox arbitrary PHP, remove information already embedded in public text or revoke direct public downloads.

### Knowledge Base
- **Does:** Edits reference articles, preserves existing article URLs and publication fields, and optionally groups articles by knowledge category with breadcrumbs and Article structured data.
- **Switch:** Settings → Website Base Tool → Custom Post Types. Independent editor, public archive, category URL, index, breadcrumb and schema controls. Previous public Knowledge Base settings carry forward.
- **Page assignments:** With the article type off, the existing `knowledge_base` page still lists WordPress posts and recognizes `knowledge-base`, `blog` and `resources`. An existing assignment stays available to the page manager even when the editor is enabled. An enabled type without an assignment uses the archive layout.
- **Use:** Automatic archive or `[hws_knowledge_index]`. Select page and post IDs on the same tab for local Core consumers.
- **Style:** Theme-only HTML. See [examples and selectors](docs/knowledge.md).
- **Extend:** Core KnowledgeSources, ContentTypeRegistry and SitemapProviders.
- **Code:** `src/ContentTypes/KnowledgeBase/`, `src/Knowledge/KnowledgeArticle.php` and `src/Knowledge/KnowledgeIndex.php`.

### Categorized FAQs
- **Does:** Stores each question as a title, answer as editor content, and its category and order separately. Uses the same answers for FAQPage and visible text.
- **Switch:** Custom Post Types → FAQs, then enable public answers and optional FAQPage markup under Knowledge Base and FAQs.
- **Use:** `[hws_faq_list category=""]` selects all answers by default or one category slug. Existing inline `[hws_faqs]` continues to work.
- **Style:** Theme-only HTML. See [examples and selectors](docs/knowledge.md).
- **Code:** `src/ContentTypes/Faq/` and `src/Knowledge/FaqList.php`.

- Listing search stays hidden on empty author, category and tag archives and remains available while visitors refine a search.

- Opted-in Elementor front pages refresh their public LiteSpeed desktop and mobile cache after relevant post changes.

- Bundles Hexa WP Core 3.69.2. Host tabs without an AJAX action follow their links. Base Tools continues to switch its dashboard tabs in place.

- Restores the WordPress REST fields declared by managed field groups through Hexa WP Core.

- Owns Organization registration and its settings independently of feature plugins. Existing Organization values are copied once from the active SFPF configuration.

- Leaves the backup-plugin blocker off where no setting has been saved. Existing selections stay in use.

- Bundles Hexa WP Core 3.67.0 with the shared PR Wire syndication formats.

- Complete admin AJAX guards use Hexa WP Core 3.66.3 while retaining action names, role requirements, nonce fields, and responses.

- Uses Hexa WP Core 3.66.0 for the existing snippet activation and debug logging, while retaining the plugin’s option keys and settings controls.

- The plugin updater uses the shared Hexa WP Core 3.65.3 configuration with its existing settings. Active legacy plugin files migrate through Core with the same activation behavior.

- Bundles Hexa WP Core 3.65.2. WordPress refuses updates of Git copies before downloading, even when another plugin overrides the pre-install response.

- Bundles Hexa WP Core 3.65.1. WordPress and the Update Center direct Git copies to Git and clean ignored metadata from the downloaded update package. Base Tools uses Core for this check and cleanup.

- Bundles Hexa WP Core 3.65.0. Core editors can edit flexible-content layouts, grouped and seamless clones, and map locations using the existing WordPress field storage.

- The testimonial quote and user-profile migration tests exercise native Hexa WP Core Fields with WordPress metadata fixtures.

- Website Settings, field diagnostics, and View As User identify Core fields.

- The User Profile field migration identifies Hexa WP Core in its field-engine error message.

- Bundles Hexa WP Core 3.64.0. Website Settings, Website Identity and profile fields use Core with their existing keys. Legacy primary-entity migration reads founder, website and publication-user options through Core. The legacy field reference and brand gallery use Core field labels.

- Bundles Hexa WP Core 3.63.0, including the reusable read-only press-release author/person client for consuming plugins. No new Base Tools screen or visitor output is activated.

- Bundles Hexa WP Core 3.62.1 with shared domain-bound HMAC signing for JSON API calls.

### Hexa WP Core 3.61.0

Bundles Hexa WP Core 3.61.0: a shared schema structures registry (each plugin lists its page schema with modes, defaults and previews; `wp hexa schema list|preview|set`) and Person profile schema pieces. The plugin catalog checks SFPF Person Profile Integration by its real main file, `initialization.php`.

Quick Start enables Rank Math SEO output after plugin provisioning by saving Rank Math’s native optional-registration skip when no account is connected. The individual step is repeatable and preserves connected accounts, titles, descriptions, and social metadata.

### Fresh-site setup

Quick Start defaults empty permalinks to `/%postname%/`, explicitly writes and verifies the WordPress `.htaccess` block while preserving LiteSpeed/cPanel blocks, then checks an inner page. A database flush alone is not success.

`configure_smtp` installs/activates WP Mail SMTP and saves SMTP2GO through its options API, preserving other settings. Sender email/name come from the individual checklist action. Supply the site-specific key through `HWS_SMTP2GO_API_KEY` or `hws_base_tools_smtp2go_api_key`, never a visible checklist field or report. The separate test action verifies delivery.

Wordfence validates an existing or protected site-specific key through its save API. A missing key returns `site_license_registration_required` with official free-license instructions and remains incomplete until registration and terms are complete. It never calls the anonymous premium-downgrade endpoint or shares another site's key.

### Website Settings field editor

Website Settings forms use the shared Hexa WP Core field editor.

### One-click login destinations

Code's `wptoolkit:login <domain> --redirect=<full URL or path>` returns one link that signs in and opens that same-site page. Any login link can also carry `&redirect_to=<URL-encoded URL or path>` at click time. HWS Base Tools validates that target with WordPress and restricts it to the same site, including admin and front-end pages; an invalid target falls back to the dashboard. Already-signed-in users opening used or expired links go straight to that target. Signed-out users are redirected without caching to the login form (including the masked login slug when enabled), with an expired-link notice and the target preserved as `redirect_to`. After signing in, they land on that target. Masked login destinations are URL-encoded so all query parameters survive the redirect. Authentication remains owned by the temporary, single-use, 60-minute login handler.



### Large-site discussion policy

Quick Start closes comments and pings across registered post types, including attachments, with bounded status-only updates and post-cache invalidation. It does not save each post’s content or trigger content-save hooks. Includes imported nonstandard discussion statuses. Bundles Hexa WP Core 3.59.0.


### Dark branded login

- **Does:** shows the WordPress login screen, including the masked login address, as one dark, centered card: the site logo, "Sign in" with a welcome line, 44px fields with an accent focus ring, a styled Remember me, a full-width accent button and "Back to <site>" under the card. Wrong-password, logged-out and password-reset messages show as tinted boxes inside the card; the language switcher and privacy link are hidden. Lost and reset password screens get their own titles.
- **Switch:** WP Admin > Settings > HWS Base Tools > Features > Dark branded login. Off by default (`hws_base_tools_dark_login_enabled`). Its settings (logo URL, accent color, page background) are stored by Hexa WP Core in `hexa_plugin_core_login_theme`, so plugin sign-in pages built on Core's `LoginCard` share the same brand. An empty logo uses the Site Icon.
- **Code:** `src/FrontendContent/DarkBrandedLogin.php`; design and markup from Hexa WP Core 3.69.1 `LoginScreens` (`lib/hexa-wordpress-plugin-core/docs/login-screens.md`).

### Scroll to top

- **Does:** a fixed round Back to top button appears after scrolling past 300px and smoothly returns to the top. Native button keyboard activation, visible focus, decorative SVG and reduced-motion support are included.
- **Switch:** WP Admin > Settings > HWS Base Tools > Features > Scroll to top. On by default (`hws_base_tools_scroll_to_top_enabled`); turning it off suppresses both automatic and shortcode markup and assets. Card settings are stored in `hws_base_tools_scroll_to_top_settings`.
- **Settings route:** `/wp-admin/options-general.php?page=hws-core-tools&tab=features`. Site-relative URL: `https://YOUR-DOMAIN/wp-admin/options-general.php?page=hws-core-tools&tab=features`. Canonical site's settings URL: https://wellnessvoice.com/wp-admin/options-general.php?page=hws-core-tools&tab=features (requires this release). No site settings are changed by publishing a release.
- **Use:** automatic on public frontend pages, or put `[hws_scroll_to_top]` in an Elementor footer Shortcode widget. The first rendered button claims the request; a shortcode rendered by the footer suppresses the late automatic fallback. Repeated shortcodes also print nothing. Requires the theme's normal `wp_footer` hook for automatic output.
- **Attributes:** each omitted value inherits the card setting. Factory defaults are `position="bottom_right"` (`bottom_right|bottom_left`), `offset="24"` (0-300px, both bottom and side), `size="48"` (44-120px), `background=""`, `icon_color=""`, `hover_background=""`, `hover_icon_color=""`, `ring_color=""` (blank or #RGB/#RRGGBB), `show_after="300"` (0-20000px), `hide_mobile="0"` (0|1; hides at 767px and below), `style="default"` (`default|depth|none`), `class=""` (space-separated CSS classes). Attributes cannot enable a disabled feature.
- **Example shortcode:** `[hws_scroll_to_top position="bottom_left" offset="32" size="56" background="#123456" icon_color="#ffffff" hover_background="#345678" hover_icon_color="#ffffff" show_after="500" hide_mobile="1" style="default" class="footer-top"]`.
- **Style:** blank backgrounds inherit Elementor `--e-global-color-primary` / hover `--e-global-color-secondary` with #2563eb / #1e40af fallbacks. Blank icons inherit `--e-global-color-background` with white fallback. Override `--hws-stt-bg`, `--hws-stt-icon`, `--hws-stt-hover-bg`, `--hws-stt-hover-icon`, `--hws-stt-ring`, `--hws-stt-offset`, `--hws-stt-size`. `style="depth"` (Layered depth) draws a shaded disc with an inner highlight and layered shadow, a decorative ring that fills with the reader's scroll progress (blank `ring_color` uses `--e-global-color-accent`), a lift on hover and a press-in on click; reduced motion removes the entrance, lift and ring animation. `style="none"` keeps the HTML and behavior while omitting the round fixed design rules.
- **Code:** `src/FrontendContent/ScrollToTop.php`, `assets/css/scroll-to-top.css`, `assets/js/scroll-to-top.js`.
- **Assets:** CSS and JavaScript print once with the first enabled button, never on an admin page or while off. No extra request or jQuery dependency. See [asset loading](docs/asset-loading.md).
- **Design example:** the exact default runtime button and its CSS follow. For a static design draft, remove `hidden` to show it; the plugin script normally controls this attribute. Use `hws-scroll-to-top--bottom_left` instead of `--bottom_right` for left placement. Hover uses `:hover`, keyboard focus uses `:focus-visible`; the SVG follows the button color. Layered depth uses `hws-scroll-to-top--depth` and adds the ring SVG shown below as the button's first child; the script sets its `stroke-dashoffset` to the unread share of the page (100 at the top, 0 at the end). The card uses the same markup and stylesheet for its preview. [Standalone design contract](docs/scroll-to-top.md).

```html
<button type="button" class="hws-scroll-to-top hws-scroll-to-top--bottom_right hws-scroll-to-top--default" data-hws-scroll-to-top data-show-after="300" aria-label="Back to top" hidden style="--hws-stt-offset:24px;--hws-stt-size:48px;"><svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false"><path d="m6 14 6-6 6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
```

```css
.hws-scroll-to-top[hidden]{display:none!important}
.hws-scroll-to-top--default,.hws-scroll-to-top--depth{position:fixed;bottom:calc(var(--hws-stt-offset,24px) + env(safe-area-inset-bottom,0px));right:calc(var(--hws-stt-offset,24px) + env(safe-area-inset-right,0px));z-index:9999;display:grid;place-items:center;width:var(--hws-stt-size,48px);height:var(--hws-stt-size,48px);min-width:44px;min-height:44px;padding:0;border:0;border-radius:50%;cursor:pointer}
.hws-scroll-to-top--default{background:var(--hws-stt-bg,var(--e-global-color-primary,#2563eb));color:var(--hws-stt-icon,var(--e-global-color-background,#fff));box-shadow:0 3px 12px #0003;transition:background-color .2s,color .2s}
.hws-scroll-to-top--default.hws-scroll-to-top--bottom_left,.hws-scroll-to-top--depth.hws-scroll-to-top--bottom_left{right:auto;left:calc(var(--hws-stt-offset,24px) + env(safe-area-inset-left,0px))}
.hws-scroll-to-top--default:hover{background:var(--hws-stt-hover-bg,var(--e-global-color-secondary,#1e40af));color:var(--hws-stt-hover-icon,var(--e-global-color-background,#fff))}
.hws-scroll-to-top--default:focus-visible{outline:3px solid var(--e-global-color-primary,#2563eb);outline-offset:4px}
.hws-scroll-to-top svg{display:block;pointer-events:none}
.hws-scroll-to-top--depth{--hws-stt-fill:var(--hws-stt-bg,var(--e-global-color-primary,#2563eb));--hws-stt-accent:var(--hws-stt-ring,var(--e-global-color-accent,#38bdf8));background:var(--hws-stt-fill);background:radial-gradient(120% 120% at 30% 18%,color-mix(in srgb,var(--hws-stt-fill) 76%,#fff) 0%,var(--hws-stt-fill) 52%,color-mix(in srgb,var(--hws-stt-fill) 78%,#000) 100%);color:var(--hws-stt-icon,var(--e-global-color-background,#fff));box-shadow:inset 0 1px 0 #ffffff38,inset 0 -3px 8px #00000059,0 0 0 1px #ffffff12,0 2px 4px #0000002e,0 12px 28px -8px #00000080,0 10px 30px -12px color-mix(in srgb,var(--hws-stt-accent) 75%,transparent);transition:transform .28s cubic-bezier(.2,.8,.2,1),box-shadow .28s,color .2s;animation:hws-stt-in .36s cubic-bezier(.2,.8,.2,1)}
.hws-scroll-to-top--depth .hws-stt-ring{position:absolute;inset:0;width:100%;height:100%;transform:rotate(-90deg);overflow:visible}
.hws-stt-ring circle{fill:none;stroke-width:2.4}
.hws-stt-ring-track{stroke:currentColor;stroke-opacity:.16}
.hws-stt-ring-progress{stroke:var(--hws-stt-accent);stroke-linecap:round;transition:stroke-dashoffset .12s linear,stroke .2s}
.hws-scroll-to-top--depth>svg:not(.hws-stt-ring){position:relative;transition:transform .28s cubic-bezier(.2,.8,.2,1)}
.hws-scroll-to-top--depth:hover{--hws-stt-fill:var(--hws-stt-hover-bg,var(--e-global-color-secondary,#1e40af));color:var(--hws-stt-hover-icon,var(--e-global-color-background,#fff));transform:translateY(-3px);box-shadow:inset 0 1px 0 #ffffff47,inset 0 -3px 8px #00000059,0 0 0 1px #ffffff1a,0 4px 8px #0000002e,0 18px 36px -10px #0000008c,0 14px 38px -12px color-mix(in srgb,var(--hws-stt-accent) 90%,transparent)}
.hws-scroll-to-top--depth:hover>svg:not(.hws-stt-ring){transform:translateY(-2px)}
.hws-scroll-to-top--depth:hover .hws-stt-ring-progress{stroke:currentColor}
.hws-scroll-to-top--depth:active{transform:translateY(0) scale(.94);transition-duration:.1s;box-shadow:inset 0 2px 6px #00000073,inset 0 -1px 0 #ffffff1f,0 0 0 1px #ffffff12,0 1px 2px #0000004d,0 4px 12px -6px #00000080}
.hws-scroll-to-top--depth:focus-visible{outline:3px solid var(--hws-stt-accent);outline-offset:4px}
@keyframes hws-stt-in{from{opacity:0;transform:translateY(10px) scale(.9)}}
@media(max-width:767px){.hws-scroll-to-top--hide-mobile{display:none!important}}
@media(prefers-reduced-motion:reduce){.hws-scroll-to-top,.hws-scroll-to-top svg,.hws-stt-ring-progress{transition:none;animation:none}.hws-scroll-to-top--depth:hover,.hws-scroll-to-top--depth:active,.hws-scroll-to-top--depth:hover>svg:not(.hws-stt-ring){transform:none}}
```

Layered depth ring (first child of the button when `style="depth"`):

```html
<svg class="hws-stt-ring" viewBox="0 0 48 48" aria-hidden="true" focusable="false"><circle class="hws-stt-ring-track" cx="24" cy="24" r="20.5" pathLength="100"/><circle class="hws-stt-ring-progress" cx="24" cy="24" r="20.5" pathLength="100" stroke-dasharray="100" stroke-dashoffset="100"/></svg>
```

The full stylesheet, both styles included, is [assets/css/scroll-to-top.css](assets/css/scroll-to-top.css).

For an interactive standalone draft, copy the [runtime JavaScript](assets/js/scroll-to-top.js) below this button. It controls `hidden` based on `data-show-after`; reduced motion uses instant scrolling even if the theme enables smooth scrolling in CSS.


- Shared heading placement options survive deferred nested Theme Builder rendering with document-scoped context and parent restoration. Ambiguous multiple placements are never guessed.

- Founders attachment portraits use WordPress responsive image markup, including srcset, dimensions and automatic lazy-image sizes; custom photo URLs and avatars keep their previous output.
- People search supports `search_threshold="0"` to show the search form for every nonempty directory (default threshold 10). Existing `search="always"` also forces visibility; `search="0"` still hides it. [People search controls](docs/people-search-visibility.md).
- Team portrait `photo_sizes` can be configured in the Team tab or per shortcode, allowing custom layouts to declare their actual image box widths. Empty preserves the original grid sizing. [Team image hints](docs/team-directory-markup.md).


- Opt-in current-query sizing supports search, author, category and tag listings: explicit widget batch size, editorial batch size, then the site Reading setting. Query constraints and pagination are retained.
- Team directory supports `markup="svg"` (also a Team tab default): span-wrapped names and SVG profile arrows; classic output remains the default. [Markup contract](docs/team-directory-markup.md).

### Optional breadcrumb trail per heading placement
- **Does:** native Template widgets accept middle crumbs as one Label|URL pair per line; Home and the current plain title are automatic. Empty input preserves the normal Rank Math trail, scoped to the current placement.
- **Use:** Template > Shared heading options > Breadcrumb middle crumbs.
- **Details:** [Shared heading options](docs/shared-heading-options.md#optional-breadcrumb-middle-crumbs).

### Optional facts per heading placement
- **Does:** native Template widgets accept Label|Value facts and About/Team markup variants, hidden when empty. Safe links are supported; the saved heading owns the skin.
- **Use:** Heading facts and Facts style under Shared heading options; place [hws_heading_facts] in a native Shortcode widget.
- **Details:** [Shared heading options](docs/shared-heading-options.md#optional-heading-facts).

### Embedded template styles in the head
- **Does:** on a single page, post or template, the styling of every Elementor template placed by a Template widget or used as a loop grid's card (nested too), plus those widgets' own styles, loads in the page head instead of the end of the body. The page's first paint is already styled, so it no longer shows unstyled and then jumps. Page output is unchanged.
- **Use:** automatic wherever Elementor is active; nothing to set.

### Shared Elementor heading placements
- **Does:** native Template widgets can supply an eyebrow, intro (with saved page-excerpt fallback), optional intro maximum width, title variant, padding and text-spacing set, and an optional role custom field to one saved heading. Unconfigured widgets preserve the UI/default appearance.
- **Use:** Template > Shared heading options; native Heading widgets use the Shortcode dynamic tag with [hws_heading_field name="title|eyebrow|intro|role"]. Plain titles read the main queried object, never the loop post or SEO document title.
- **Details:** [Shared heading options](docs/shared-heading-options.md).


- Bundles Hexa WP Core 3.57.0 (sitemaps make their pages visible to Google when turned on); earlier Core 3.54.0 whose sitemap rules can differ by site type.

- [Unstyled editorial surfaces](docs/editorial-surfaces.md): tag fields and clouds, item labels/excerpts, page breadcrumbs and contents lists. Optional current-query sizing and heading anchors stay off until configured.
- Settings-driven term description, canonical and robots rules live beside description fallbacks on the SEO tab. No site-specific URLs or document IDs ship in code.

### Newsletter signup collector
Collects email signups into one or more newsletters stored on the site. It never sends marketing email. Off until switched on. Full guide: [docs/newsletter.md](docs/newsletter.md).

- **Quick start:** Settings > HWS Base Tools > Newsletter. Switch on **Collect newsletter signups** under Site defaults, type a newsletter name (its ID fills in as you type), click **Create newsletter**, then paste the shortcode it shows, for example `[hws_newsletter list="weekly-digest"]`, into a page.
- **Multiple newsletters:** each has its own name, ID, notice email, form design and messages. A blank field uses the site default. Removing a newsletter keeps its subscribers.
- **Everything is AJAX:** creating, opening, saving and removing newsletters, deleting subscribers and saving site defaults all happen without a page reload, and the address bar follows the open newsletter. The visitor form also submits without a reload (a no-JavaScript fallback still works).
- **Create from PHP:** `Newsletters::create(['name' => 'Weekly digest'])` returns the record or a `WP_Error`; `Newsletters::ensure([...])` creates it only if missing; also `get()`, `all()`, `update($id, [...])`, `remove($id)`. Class: `HWS\BaseTools\Newsletter\Newsletters`.
- **Create from a hook:** `do_action('hws_base_tools_create_newsletter', ['name' => 'Weekly digest']);` creates it once and is safe to run on every page load. Listen with `hws_base_tools_newsletter_created`, `_updated` and `_removed`.
- **Create over REST (administrators):** `GET|POST /wp-json/hws-base-tools/v1/newsletter/newsletters`, `GET|POST|PATCH|DELETE /wp-json/hws-base-tools/v1/newsletter/newsletters/<id>`. See [Creating newsletters](docs/newsletter.md#creating-newsletters).
- **IDs:** made by Hexa WP Core's `SlugConverter` (the same rules run live in the browser through Core's `SlugField`): "Spring Café & News!" becomes `spring-cafe-and-news`. An ID cannot change after creation.
- **Tests:** `wp eval-file wp-content/plugins/hws-base-tools/tests/newsletters-api.php` (IDs, PHP API, hook, REST, AJAX) and `tests/newsletter-integration.php` (signups, mail, privacy).
- **Pull APIs:** administrator-only `newsletter/lists` exposes list totals, `newsletter/submissions` scans ascending IDs, and `newsletter/deleted` exposes privacy-safe tombstones with a separate deletion cursor. Admin deletion and privacy erasure journal atomically; readers can reconcile removals. All reads work disabled and use no-store. See [API contracts](docs/newsletter.md#lists-submissions-and-deletion-feed).
- **No-JavaScript:** posts to the current front-end page and redirects back with a signed result flag, compatible with hidden wp-admin. Results use the same status element and configured messages.
- **Read API:** authenticated administrators can GET `/wp-json/hws-base-tools/v1/newsletter/subscribers` with optional list, per_page, after_id and upper_id. Read-only cursor scans work while collection is off. Use WordPress application passwords over HTTPS; no downstream service is hard-coded.
- **Messages:** Newsletter tab defaults for success, duplicate and failure; per-form `success`, `duplicate`, `error` overrides (plain text, 2000 bytes). Blank failure preserves specific field instructions. Signed configuration and no-JavaScript results use the same copy.
- **Result styles:** `hws-newsletter__status--success`, `--duplicate`, `--error`; form `data-state` remains created/duplicate/error. Simple/rounded show accessible green success and red errors; none remains unstyled.
- **Notification email:** subject `Newsletter: Name <email> - domain`, sent from `Site Name <no-reply@domain>` with Reply-To the subscriber; names are cleaned so they cannot add mail headers. Needs SMTP2GO (or another authenticated sender) on the domain.
- **Does:** collects email signups, optional name and consent, reports duplicates, pages recent rows, deletes individual subscribers, exports CSV and sends optional signup notices with source metadata.
- **Switch:** Settings > HWS Base Tools > Newsletter (`hws_base_tools_newsletter`), disabled by default.
- **Use:** `[hws_newsletter]`; [all parameters, defaults, setup and commands](docs/newsletter.md).
- **Style:** no CSS by default; simple and rounded options, stable `hws-newsletter__*` classes.
- **Example:** [HTML, built-in CSS and Elementor selector example](docs/newsletter.md); Newsletter admin tab has a preview.
- **Extend:** `hws_base_tools_newsletter_signup` receives ID/list; `hws_base_tools_newsletter_notification` receives mail handoff result/ID.
- **Code:** `src/Newsletter/NewsletterModule.php`, Core `FrontendForms/SubmissionStore.php`, `assets/newsletter/newsletter.js`.



- Configurable per-post-type Rank Math breadcrumb trails: section label/URL, taxonomy, and excluded default or named terms.
- Opt-in search description fallbacks per post type, from ordered fields/excerpt and a title/site-name template. Existing descriptions win. Settings and schema API: [SEO fallbacks](docs/seo-fallbacks.md).

- Native homepage, category, tag and search layouts are owned here in src/Pages/PageTypes.php.

- Canonical page catalog: [src/Pages/PageTypes.php](src/Pages/PageTypes.php) defines titles, addresses, parents, designs, default states, conditions and content sources. Ordinary-page adapters preserve existing assignments; query layouts and repeated profiles stay outside page creation.
- Every page a site's default menus link to is in the page catalog: the contact page is named Connect (`/connect/`, the old `/contact/` address still matches), a Sitemap page, and company pages that are off by default (Services, Knowledge Base, Client Portal, Pay Invoice, Service Forms, Downloadable Assets).
- Sitemaps are recommended by the plugin, not by Rank Math: turning a sitemap on in the Sitemaps tab also makes its pages visible to Google when Rank Math had them hidden, and every news site gets the News sitemap recommended without a Google News approval switch.
- Site-type sitemap rule: on a company or shop site the authors sitemap is recommended only when more than one author has posts. The sitemap lookup uses the site type saved in Website Identity.

- **Search console, Instant Indexing and recommended sitemaps screens:** the Search Console tab shows registration, owners, one checklist of every sitemap on the site or in Google, tagged Recommended and with its Google state, to submit or remove the ticked ones, a page check, reindex requests and a link to Search Console; the Instant Indexing tab shows whether Rank Math's IndexNow works, its key file, what it sends on its own, the latest answers and a test send; the Sitemaps tab opens with every recommended sitemap, the plugin recommending it, Rank Math's current setting, a change button only where they differ and the "more than X" conditions. Builder templates, theme parts and shop internals sit in a collapsed "Hidden: usually junk" list with one "turn all off" button and a "Move to main list" button on each. Sitemaps owned by another HWS plugin show read-only in a grayed group with a link to that plugin's Sitemaps settings. Nothing changes in Rank Math until a button is pressed.

- **Import external featured images:** explicit `wp hws media import-external-featured [--dry-run] [--post-type=<type>] [--meta-key=<key>]` imports source URLs (default `fifu_image_url`, with detection of FIFU placeholder attachments even when their post URL meta is missing) into ordinary WordPress attachments, generates registered sizes, derives filenames and alt text from titles, and reuses local media by URL hash. Prints one JSON result per post. Passive SVG artwork is validated and imported with native vector dimensions without enabling SVG uploads globally. Dead or invalid images leave the current featured image intact. No automatic downloads or visitor output. See [command details](docs/external-featured-images.md).

- Sitemap helper exclusions, collision-safe change actions, and company/store-only local business recommendations.

- Instant Indexing diagnostics, root key verification, recent response codes and one-page IndexNow test. [Endpoints](docs/instant-indexing-engine.md).

- Direct protected Google Search Console engine with exact-domain, parent-domain and HTTPS URL-prefix discovery shared by every action, sitemap submission, URL inspection and explicit Indexing API errors. [Endpoints](docs/search-console-engine.md).

- Shared Core sitemap recommendation engine, saved conditions and explicit Rank Math administrator actions. [Endpoints](docs/sitemap-engine.md).

- **Display Conditions**: opt-in named site conditions, native Elementor visibility, WP-CLI management and a report-first JetEngine migration. [Documentation](docs/display-conditions.md).

### Form protection
- **Does:** independent honeypot, signed minimum-fill-time and browser-header checks reject only the current submission in Elementor Pro, Contact Form 7, Gravity Forms and WPForms. One bot check selects none, Cloudflare Turnstile or invisible reCAPTCHA v3; both providers can never run together.
- **Screen:** status list first, then the master switch, one switch per check with what it does, and the bot check as one choice with only its keys shown.
- **Switch:** master switch remains off on new sites; independent switches and provider choice are in Security, Form protection, saved in `hws_base_tools_form_protection` and exposed by `wp hws forms protection status|set`.
- **Defaults:** two distinct stable honeypot names per form; three-second minimum; header check off until enabled; Turnstile selected at first key setup; reCAPTCHA score 0.5. Both secrets use Core's protected credential store and are refused in CLI arguments.
- **Read:** `wp hws forms blocked` and the administrator-only `/wp-json/hws-base-tools/v1/form-protection/blocked` endpoint expose only time, form, IP and reason. `wp hws forms signals` reads missing-language signals, which never reject a submission.
- **Use:** automatic native validation; no firewall, redirects, site-wide blocks or external notification changes. Exact official Cloudflare development key pairs are supported for controlled acceptance tests; real keys retain strict hostname and action checks.
- **Code:** `src/FormProtection/` and form-scoped `assets/form-protection/protection.js`.
- **Details:** [Settings, native hooks, markup, reason codes and tests](docs/form-protection.md). [Acceptance evidence](docs/form-protection-acceptance.md).



- **AJAX Navigation (off by default):** locally bundled Turbo Drive, safe exclusions, ordered assets, connected permanent media, empty-state history restoration, teardown-safe Elementor filters and a page lifecycle API. Includes an AJAX Navigation settings tab, a guard against competing podcast-player navigation, gtag/GTM hooks without duplicate events, and PHP tests. [Integration, opt-outs and known limits](docs/ajax-navigation.md). [Live acceptance results and known site conditions](docs/ajax-navigation-acceptance.md).

- **Default featured image loop fix:** the stand-in image no longer loops with plugins that ask for a featured image while a file is looked up (FIFU), which had run every page out of memory.
- **People search text and visibility:** `placeholder` and `search_label` customize field text; `search="always"` keeps search visible on small lists. All defaults remain unchanged.

- **People chips and team paging:** opt-in `filter_layout="chips"` on people search; `[hws_team_members per_page="10" pagination="load_more" search="1" design="none"]` searches team-post names and pages them. `directory="team"` routes to team posts. [Markup and binding](docs/people-chips-team-paging.md).

- Plugin updates use published release-tag artifacts through Hexa WP Core 3.46.3, with no branch-archive fallback.


### RSS feeds from navigation or selected terms
- **Does:** Lists only the populated category or tag feeds selected by a navigation menu or explicit term IDs, slugs or names, in selection order. Unknown selectors return no term rows.
- **Use:** `[hws_rss_feeds only="categories" menu="header"]` or `[hws_rss_feeds only="categories" terms="news,entrepreneurs"]`. Both selectors together intersect; existing feed settings remain respected.
- **Switch:** Opt-in shortcode attributes; no change to existing pages.
- **Details:** [RSS feed selection and markup](docs/rss-feeds.md#select-navigation-feeds).
- **Code:** `src/SitemapTools/FeedListShortcode.php`.

### People directory search
- **Does:** Searches public people by name with Byline writers, Contributors and Staff filters from SMP's configured lists; supports load more, infinite loading and numbered pages.
- **Switch:** Opt in with `profile="people"` or an SMP people list's `layout="rows"`; existing post searches are unchanged. Search appears only above ten eligible people.
- **Use:** `[hws_search profile="people" directory="people"]`; directory may be `people`, `byline`, `contributor` or `staff`.
- **Style:** Core `hls-*` classes and `--hls-*` properties; wrapper `hws-people-directory`.
- **Example:** [People directory markup and integration](docs/hws-search.md#people-directories).
- **Extend:** `hws_base_tools_people_directory` supplies exact public IDs, groups and renderer; `hws_base_tools_render_people_search` renders an owner-supplied directory.
- **Code:** `src/FrontendContent/PeopleSearchProfile.php`; exact-list query scoping preserves saved/newest-story order beyond 1,000 people without callback-sort truncation.


### Elementor custom font import
- **Does:** administrator-only `wp hws elementor font import <family> <file-or-https-url> --weight=400 --style=normal --user=<administrator>` imports WOFF2 and WOFF into native Elementor Pro Custom Fonts. Variable files are preserved byte-for-byte, including optical-size axes; import each required CSS weight/style separately.
- **Safety:** validates the container signature, length and header; allows only that validated file during its sideload. No global upload MIME changes, REST route or front-end assets. Requires `manage_options` and `upload_files`.
- **Repeat builds:** an identical face is a no-op. `--replace` changes only that weight/style/format and preserves other faces and old attachments.
- **Details:** [Custom font command](docs/elementor-custom-fonts.md).

### Page collections and magazine issue queries
- **Does:** adds native Page Collections to pages, with editor, Quick Edit, bulk edit and REST support. Classification changes term relationships only, leaving page content, parent, date, featured image and URL intact. There is no public collection archive or added front-end output.
- **Use:** Pages → Page Collections: create **Magazine issues** with slug `magazine-issues`. Assign it to each issue page using the page editor or Pages bulk edit. Any site can use additional collections for other editorial groups.
- **Elementor Pro:** Loop Grid → Query: Source **Pages**, Query ID `hws_magazine_issues`; set Items Per Page to **8** and use no additional include filters. Published marked pages are ordered by publication date descending, then ID descending for ties. Size and pagination remain widget controls. An empty collection returns no pages.
- **Loop item:** use dynamic Featured Image linked to Post URL, Post Title and Post Date. The query does not create cover images. A View more button may link to an existing magazine landing page or a page with the same query and pagination; it does not create that landing page.
- **Details:** [Page collections](docs/page-collections.md).
- **Code:** `src/ContentTypes/PageCollections.php`.

### Featured image orientation
- **Does:** heroes are designed for a landscape featured photo. When a story's featured photo is portrait or square, it is marked with its shape (`hws-fi-landscape`, `hws-fi-portrait`, `hws-fi-square`, from the photo's saved width and height) and the hero shows it whole on a soft backdrop inside the same box instead of zooming in and cutting it. Landscape photos fill the box. On phones a portrait box turns 4:5, capped at 70% of the screen height. No script.
- **Delivery:** tagged hero widgets use measured responsive WebP candidates up to 2560px (bounded by the source), with actual CSS box widths in `sizes`. Story cards use their own 570px ceiling. See [hero delivery](docs/card-image-renditions.md#responsive-heroes).
- **Markup:** the aspect box, full-width image link, and portrait/square fallbacks support both Elementor widget containers and optimized Image widgets without a container.
- **Use:** add the CSS class `hws-fi-hero` to the hero's Image widget (16:9 box), plus `hws-fi-hero--3x2` for a 3:2 box. Optional variables: `--hws-fi-focus` (photo focus point), `--hws-fi-backdrop` (fallback backdrop).
- **Settings:** Site & Brand → Featured Image Orientation: one switch for the front page and one for each content type whose single page shows a featured image. All are on by default; nothing changes until a hero carries `hws-fi-hero`.
- **Details:** [Featured image orientation](docs/featured-image-orientation.md).
- **Code:** `src/FrontendContent/FeaturedImageOrientation.php`, `assets/frontend/featured-image-orientation.css`.

### Team landing page
- **Does:** Team Member profiles have no post-type archive, so a real Team page at `/team/` remains the landing page for `[hws_team_members]`. Individual profile URLs remain available, matching Services' landing-page behavior. Flush rewrite rules after upgrading an existing site.
- **Code:** `src/ContentTypes/SharedContentTypes.php`.

### Responsive card photo renditions
- **Does:** registers proportional 400px and 570px WebP copies for story cards. Elementor Loop Grid, Loop Carousel, Posts and Archive Posts put static `src`, `srcset` and breakpoint-aware `sizes` in the HTML. External photos get reusable static files from the same render path. The compact profile grid uses a 72px WebP in its 45.5px photo slot. Existing photo links, crop, loading attributes and originals stay intact.
- **Where:** card-sized images in Elementor lists. WordPress makes the copies on upload and existing attachments can be backfilled independently.
- **Assets:** cards require no browser script. Opted-in heroes retain their measuring script and byline avatars retain their existing server-side cache.
- **Details:** [Card image renditions](docs/card-image-renditions.md).
- **Code:** `src/FrontendContent/CardImageRenditions.php`, `src/FrontendContent/CardImageDelivery.php`, `src/FrontendContent/CardImageFiles.php`.


### Hidden admin access message
- **Does:** logged-out visitors to `/wp-admin/` see a Hexa Cloud Services notice linking to `https://hexacloudservices.com/` and `https://hexatiger.com/`, plus email and WhatsApp support. Every link opens in a new tab, and the closing sentence links both HexaTiger and Hexa Cloud Services. The email goes to `support@hexacloudservices.com`; its subject starts with the site's canonical domain, followed by ` - Login URL Request`. "Message 24/7 support. Click here." links to `https://wa.me/14152129449` (+1 415-212-9449). The page keeps HTTP 404, disables caching, and never exposes the masked login URL.
- **Switch:** Settings → HWS Base Tools → Security → Masked Login; masking and "Hide /wp-admin/ from guests" enabled (`hws_login_mask_options`).
- **Use:** automatic; logged-in access and existing management-tool exceptions are preserved.
- **Example:** [Message HTML and link behavior](docs/hidden-admin-access.md).
- **Code:** `src/Security/legacy-login-mask.php` (`Login_Masking::render_admin_access_notice`).

### Expired login link message
- **Does:** when a one-click login link from Code's WP Toolkit has expired or was already used, shows "This login link has expired or was already used. Ask for a new one." with a link to the login page (HTTP 410) instead of WordPress's bare "0"; a logged-in user goes to the dashboard.
- **Switch:** always on; it answers only the `hws_auto_login` admin-ajax action, which a valid link's temporary file handles first.
- **Code:** `src/Security/LoginLinkFallback.php`.

### Font smoothing
- **Does:** draws text smoothly (antialiased) on every front-end page, so light text on dark backgrounds no longer looks bolder than the design on Mac browsers.
- **Switch:** on by default; option `hws_font_smoothing` set to `0` turns it off.
- **Use:** automatic, one small style in the page head (`#hws-font-smoothing`). Never add the same rule in Elementor or the theme.
- **Code:** `src/FrontendContent/FontSmoothing.php`

### Skip to content link
- **Does:** the Hello Elementor theme's hidden "Skip to content" link (for keyboard and screen reader users) points at a spot only Hello's own page layout has. On pages with an Elementor Pro header, Base Tools prints an empty anchor right after the header and points the link to it, so it always lands on the page content. Nothing visible changes; always on.
- **Code:** `src/FrontendContent/SkipLinkTarget.php`

### Reading progress bar
- **Does:** a progress line at the top of the page that fills as the visitor scrolls.
- **Switch:** Features → Reading Progress Bar (`enable_reading_progress_bar`). Style `hws_reading_progress_style`: `thin`, `track`, `glow`, `floating`, `segmented`. Colour `hws_reading_progress_color`. Thin-line glow `hws_reading_progress_glow`: boolean, off by default, switchable per site; affects only `thin`, with matching live admin previews. Where it shows `hws_reading_progress_scope`: `posts`, `posts_front_page`, `sitewide`, `selected` (with `hws_reading_progress_post_types`, `hws_reading_progress_front_page`).
- **Layer:** always on top: the bar uses the highest possible stacking layer (`z-index: 2147483647 !important`), so sticky headers, Elementor sections, cookie banners and popups never cover it.
- **Use:** automatic, printed right after `<body>`. Never build a second progress bar on a page; configure this one.
- **Height and contrast:** `hws_reading_progress_height` accepts 0 (original design height) or 1–24 px, including 3. `hws_reading_progress_adaptive` defaults off; when on, `hws_reading_progress_light_color` (default `#ffffff`) is used over dark backgrounds and `hws_reading_progress_dark_color` (default `#111111`) over light ones. No site-type dependency. [Background detection and markup](docs/reading-progress.md).
- **Article scope:** `[hws_reading_progress target=".article-body" offset_target=".site-header"]` measures the selected body below the selected fixed header. Both selectors are optional; omit `target` for page progress. [Boundary and fallback behavior](docs/reading-progress.md).
- **Use inline:** `[hws_reading_progress label="Read" class=""]` adds a themeable track and percentage, synchronized by the same scroll listener as the top bar. An empty label omits it. It respects the existing feature switch and page scope.
- **Style:** `#hws-reading-progress.hws-reading-progress--<style>`, `.hws-reading-progress__track`, `.hws-reading-progress__fill`; variables `--hws-reading-progress-color`, `--hws-reading-progress-soft`, `--hws-reading-progress-glow`.
- **Code:** `src/FrontendContent/ReadingProgress.php`

### Site logo and brand assets
- **Does:** outputs a saved Brand Assets image (logo, logo with text, icon) without distortion, or its URL.
- **Switch:** HWS Base Tools → Brand Assets (ACF Assets group).
- **Use:** `[site_logo key="logo" size="full" output="img" width="" height="" class="" alt="" loading="lazy" style=""]` (alias `[hws_brand_asset]`, `type=""` also accepted); `output="url"` returns the URL. Pass `loading="eager"` in headers.
- **Code:** `src/BrandAssets/legacy-brand-functions.php`



### Logo 1:1 artistic

A Brand Assets slot for a square logo with artistic brand depth (framing, accent shapes, texture), beside the basic Logo 1:1. Set it with `wp hws brand set logo_artistic_1x1 <attachment-id-or-file>`; it must be square.

### Login screen logo

The WordPress login screen shows the first Brand Assets logo that is set: Logo with text, then Logo, then the Site Icon. The Brand Assets dashboard shows which one is used and whether it is on. Switch it with the Custom Login Logo feature or `wp hws brand login on|off`; `wp hws brand login get` reads the state and source back.
### Default featured image

A Brand Assets slot for one 1200x630 image. While it holds an image, every post without its own featured image shows it on the site (cards, article pages and link previews read it as the featured image); nothing is saved to posts, editors still see the post as having none, and clearing the slot turns it off. Set it with `wp hws brand set default_featured <attachment-id-or-file>`; other post types can opt in through the `hws_base_tools_default_featured_image_post_types` filter.
### Brand asset gallery
- **Does:** the saved Brand gallery as a responsive grid, URL list or ID list.
- **Use:** `[brand_asset_gallery size="medium" output="grid|urls|ids" columns="4" class="" loading="lazy"]` (alias `[site_gallery]`).
- **Code:** `src/BrandAssets/legacy-brand-functions.php`

### Site identity (company or person basics)
- **Does:** holds the website's basic identity, generic for any site: on Website & Primary Entity, "This website represents: a company / a person / neither", each with its own short form. Founding dates accept YYYY, YYYY-MM, or YYYY-MM-DD, preserving known precision in the identity API, schema consumers and page shortcodes (including format="year", "raw" and "sentence"); legacy YYYYMMDD dates remain readable. Company (founding date and city show only when the site represents a company, never on a person and never inside founders): name, legal name, other names, short description, logo, website, founding date, founding city (and link), founders (read from the Founders tab; no picker here), headquarters (city, address, link), parent company (name, link), contact email, phone, mission, online profiles. Person: name, user account, job title, short bio, photo, online profiles. Fields are defined in code through Hexa WP Core's field layer (works with or without ACF) and stored as options `options_hws_site_represents`, `options_hws_company_*`, `options_hws_person_*`.
- **Use (PHP):** `hws_site_identity()` returns `[ 'type' => 'company'|'person'|'none'|'', 'company' => [...], 'person' => [...] ]`; `hws_site_identity( 'company.name' )`, `hws_site_identity( 'person.job_title' )`, or a bare key (`'name'`, `'email'`) for the type the site represents. Logo and photo are attachment IDs, founders and user are user IDs, other names, profiles, parent names and parent URLs are ordered lists. Parent names and URLs match by position; their fields store one item per line. `hws_site_identity_edit_url()` is the edit screen. Check `function_exists( 'hws_site_identity' )` first.
- **Use (shortcode):** `[hws_site_identity field="company.name"]`, `[hws_site_identity field="mission"]`, `[hws_site_identity field="profiles" sep=" | "]`, `[hws_site_identity field="logo" size="medium"]` (image), `[hws_site_identity field="founders"]` (names).
- **Showing it in another plugin:** read it with `hws_site_identity()` and put Hexa WP Core's `SourceBanner::render( [ 'owner' => 'HWS Base Tools', 'edit_url' => hws_site_identity_edit_url() ] )` above it ("Original content at HWS Base Tools. Click here to edit."). Never copy the values into the other plugin.
- **Routing for skills:** basic website identity (who the site represents, company or person basics, contact email, mission, social profiles, headquarters) is read and edited here. Founders are picked only on the Founders tab (see Founders). Publication-specific information (DMCA, policies, editorial pages, founding-date page, publication standard pages) belongs to SMP Publication Integration. The older Website Settings fields (founder, website group) are kept for old shortcodes but are superseded; write new values to Site identity.
- **Safe during startup:** read during plugin startup (before ACF has started), the lookup returns the stored option values instead of reading fields, so an early caller can never start ACF too early and crash the site.
- **Code:** `src/SiteProfile/SiteIdentity.php`, `src/SiteProfile/site-identity-functions.php`

### Site setup commands
- **Does:** saves the Website Identity and Brand Assets from WP-CLI, so setup workflows fill them through the plugin instead of the admin screens.
- **Use:** `wp hws identity get` (JSON, with the site type and the secondary site types); `wp hws identity set --type=company --site-type=news_outlet --secondary-site-types=podcast_website,hexa_pr_wire --name="..." --legal_name="..." --description="..." --website="..." --founding_date="2021-01-10" --founding_location="..." --founding_location_url="<city Wikipedia page>" --headquarters_city="..." --headquarters_url="<city Wikipedia page>" --parent_name="A | B | C" --parent_url="https://a.example | https://b.example | https://c.example" --email="..." --phone="" --mission="..." --profiles="url | url"` (any company key; lists take one item per line or " | "; an empty value clears it; founders come from the Founders tab); `wp hws brand get` (JSON: every Brand Assets slot, the favicon and the site icon, each with id, url, width and height; 0 and empty when unset); `wp hws brand set <slot> <attachment-id|file>` (slots: logo, logo_1x1, logo_text, logo_dark, logo_dark_1x1, logo_text_dark; files are imported to the media library; 1:1 slots need a square image; logo also sets WordPress' custom logo); `wp hws brand favicon <attachment-id|file>` (the favicon from its own square image, such as the brand initial) or `wp hws brand favicon --from=logo_1x1` (sets the Website Settings favicon and WordPress' site icon from that slot); `wp hws founders get|set --heading="Executives" --users=10,11 --titles="Executive | Executive" --enabled=on --profile=<user:page> --photo=<user:attachment-id|file>` (the founders section title, the founders in order with their titles, whether the list shows: on/yes/true/1 enable it and off/no/false/0 disable it; invalid values are rejected, each founder's profile page, which their card links to instead of their author archive, and each founder's portrait, shown instead of their avatar; 0 clears either).
- **Parent organizations:** names and URLs are ordered lists, one item per line or separated by pipes. The read API returns separate arrays in matching order; shortcodes join the items for display.
- **Logo routes for HTML and Elementor:** `[site_logo key="logo"]` / `[site_logo key="logo_1x1" output="url"]` (see Site logo and brand assets) for any saved slot; `[hws_site_identity field="logo"]` for the identity logo; the favicon is WordPress' site icon.
- **Code:** `src/SiteProfile/SiteSetupCommand.php`

### Website types
- **Does:** classifies the site: one primary website type and any number of secondary ones (for example a news outlet that also runs a podcast and the Hexa PR Wire distributor). Types: News Outlet, Podcast Website, Personal Website, Company Website, e-Commerce Website, Hexa PR Wire Distributor, Verified Profiles, Other; each matches one HWS website guideline layer. Set on the dashboard's Website Profile panel (the primary type in the select, the secondary types as checkboxes) or with `wp hws identity set --site-type=<primary> --secondary-site-types=<a,b>`. The plugin library offers a site-specific plugin when any of the site's types matches it.
- **Use (PHP):** `hws_get_site_type()` (primary), `hws_get_secondary_site_types()`, `hws_get_site_types()` (primary first), `hws_site_has_type( 'podcast_website' )`.
- **Code:** `src/SiteProfile/legacy-site-profile.php` (options `hws_site_type`, `hws_site_types_secondary`)

### Payments (Stripe)
- **Does:** the one Stripe connection every HWS plugin charges through (SMP Verified Profiles, SMP Contributor Network). Payments tab (`options-general.php?page=hws-core-tools&tab=payments`): a switch, off by default; when on, the secret key, publishable key and webhook signing secret, each with how to get it in Stripe and a Test key button (Hexa WP Core API key fields), the mode (test or live) and the webhook address. While off, nothing can charge and the webhook address does not exist.
- **Use (PHP):** `\HWS\BaseTools\Payments\Stripe::ready()`, `::checkout( [ 'price' | 'amount' (cents) + 'currency' + 'name' + 'interval' (month|year), 'mode' => 'payment|subscription', 'success_url', 'cancel_url', 'email', 'metadata' ] )` (returns the Checkout session with its `url`), `::request( $method, $path, $params )`; listen to `do_action( 'hws_base_tools_stripe_event', array $event )` for each signature-checked webhook event at `/wp-json/hws/v1/stripe/webhook`.
- **Code:** `src/Payments/`

### Founders
- **Does:** the website's founders, its own definition in HWS Base Tools, separate from the Primary Entity and from Website Identity (which reads it). Founders tab (`options-general.php?page=hws-core-tools&tab=founders`): on/off, section title ("Founders" by default), the people (user search, drag to order, an optional title each, one-column editor), style (Cards, List, No styling) with a live example, the HTML structure, a plugin breakdown and the shortcode breakdown. When the Primary Entity is a person marked as a founder, that person is included automatically, first; more founders are added by hand. A company Primary Entity is never on the list, so its founders (any number) are picked separately. Founding date and city are not part of founders (they are company basics). Each founder may also have a profile page and a portrait (set with `wp hws founders set`): cards and the read API then link to that page and show that portrait. Stored in option `hws_publication_founders`; on first read it is seeded from SMP's `smpi_founders`, else Website Identity's old founders field.
- **Use (shortcode):** `[hws_publication_founders]` with `style`, `columns`, `ids`, `limit`, `hide="photo,title,bio,link"`, `link`, `bio_words`, `photo_size`, `heading` (tag for each name), `section_title` (`none` hides it), `section_tag`. Prints only the founders, never the founding date; prints nothing while off. `[smpi_founders]` is an alias for pages built with SMP's shortcode and keeps the `smpi-founders` / `smpi-founder` class names.
- **Use (PHP, the read API):** `hws_publication_founders()` returns every founder in order, whether or not the section is on: `[ [ 'user_id', 'name', 'title', 'url', 'bio', 'photo' ], ... ]`; `hws_publication_founders_enabled()`; `hws_publication_founders_edit_url()`. Check `function_exists( 'hws_publication_founders' )` first.
- **Extend:** filter `hws_publication_founders_photo_url( $url, $user_id, $size )` supplies a profile photo (default: the founder's saved portrait, else the user's avatar).
- **Routing for skills:** founders are read and edited only here. SMP Publication Integration reads `hws_publication_founders()` for its search-engine data and shows the list read-only under Core's SourceBanner linking to the Founders tab; it stores no founders.
- **HTML structure and styling:** [docs/founders.md](docs/founders.md)
- **Code:** `src/Founders/Founders.php`, `src/Founders/FounderCards.php`, `src/Founders/FoundersTab.php`, `src/Founders/founders-functions.php`

### Site values and Website Settings content
- **Does:** prints a core site value or a Website Settings field anywhere, including inside Elementor text widgets.
- **Use:** `[hws_site_value field="site_name|home_url|contact_email|..." format="text|url|email|html" fallback=""]`; `[website_content field="website_mission_statement"]` for any Website Settings field; `[website_url social="linkedin"]` for the Website profile's social links; `[company id="title"]` for the primary company.
- **Code:** `src/BrandAssets/legacy-brand-functions.php`

### Founder and profile photos
- **Does:** the founder's (or any user's) profile fields and public photo gallery.
- **Use:** `[founder id="title" size="medium" output="grid" columns="4" class="" loading="lazy"]`; `[hws_profile_photos user_id="0" size="medium" output="grid" columns="4" class="" loading="lazy"]`.
- **Code:** `src/BrandAssets/legacy-brand-functions.php`, fields in `src/AcfFields/user-profile-2025.php`

### Company pages
- **Person sites:** `[hws_site]`, its alias `[hws_company]` and `[hws_if]` use the person's profile first. For mission, email, phone and headquarters (city, address and link), they also read the shared values saved in Website Identity before using site defaults.
- **Parent Network:** describes network membership without asserting ownership or operation. Website Identity keeps `parent_name` / `parent_url` separate from ordered `service_provider_name` / `service_provider_url` lists; `[hws_site field="service_provider_name"]` and `[hws_site field="service_provider_url" format="link"]` expose providers. Empty sections are omitted; all facts remain site settings, never template literals.
- **Does:** the Pages tab (`options-general.php?page=hws-core-tools&tab=pages`) owns the pages any website has: About, with Mission Statement, Founders (plus one profile page per founder), Founding Date, Headquarters, Logo, Parent Network (optional) and Team under it; Contact, Privacy Policy, Cookie Policy, Terms of Use, Accessibility, FAQs and RSS Feed at the top level. Each page sits under its parent; a page already at its usual address (or an alternative such as `her-forward-mission-statement`) is linked with its content kept, and a moved page's old address redirects (Hexa WP Core). Wording prints only the Website Identity facts that are filled in. A founding city or headquarters city always links to its Wikipedia page (its link in Website Identity), opening in a new tab, in every page text and in `[hws_site]`; `format="text"` prints the plain name. Publication pages (newsroom people, editorial policies, DMCA, press releases) belong to SMP Publication Integration, whose pages can sit under these.
- **Use:** `wp hws-pages ensure` sets every page up (existing optional pages only). `[site_page_template type="<key>"]` (alias `[hws_site_page_template]`) prints a page's wording from `templates/company-pages/<key>.html`; `[hws_company field="name"]`, `[hws_if field|page|shortcode="..."]...[/hws_if]`, `[hws_page_link key="contact"]` (a key page from any plugin) and `[hws_founder_profile user="ID"]` build it.
- **Use (PHP):** `CompanyPages::ensure_pages()`; `CompanyPages::page_id( '<key>' )` finds a key page from any plugin; `hws_base_tools_linked_page( '<key>' )` returns Base Tools' linked page ID or 0; `hws_base_tools_pages_url()` is the Pages tab. Links are stored in `hws_site_page_assignment_<key>`; founder pages carry `_hws_founder_user`.
- **Code:** `src/CompanyPages/CompanyPages.php`, `src/CompanyPages/CompanyFacts.php`, `src/CompanyPages/company-pages-functions.php`, `src/SiteStructure/legacy-pages.php`, `templates/company-pages/`
- **Last updated:** `[hws_page_updated]` prints the date the current page was last changed; Privacy Policy, Cookie Policy and Terms of Use show it at the top.

### Missing company facts notice
- **Does:** when a linked page (Headquarters, Founding Date) or another plugin's fact page lacks what it needs from Website Identity, Base Tools shows a red notice at the top of its admin pages naming the page and the missing facts, with a button to Website Identity. Headquarters needs a headquarters city or address; Founding Date (company sites only) needs the founding date and the founding city. A saved mission shorter than 3 sentences is also listed ("a mission of 3 to 4 sentences"), so a one-line slogan never passes.
- **Extend:** filter `hws_base_tools_pages_in_use` (`key => label`); a page definition's `required_facts` is checked by Hexa WP Core's `missing_facts()`.
- **Code:** `src/CompanyPages/CompanyPages.php`

### Team
- **Does:** the Team Member post type (`team-member`, archive `/team/`), its Core fields and the `[hws_team_members]` listing grid. The plugin prints only the grid; the rest of the team page is the site's own design around it.
- **Switch:** Settings → HWS Base Tools → Team (`options-general.php?page=hws-core-tools&tab=team`): one switch turns the post type, its fields and the shortcode on or off together (`enable_team_member_directory_templates` plus the Team Member content type settings). Team page defaults in `hws_team_page_settings`.
- **Use:** `[hws_team_members style="portrait_grid|editorial_list|compact_directory" design="default|none" columns="3" limit="24" orderby="menu_order|title|date" order="ASC|DESC" show_excerpt="1" link_profiles="1" featured_only="0" category="" roles_first="Founder, Co-Founder, CEO, President, COO, CTO"]` (people whose position is in `roles_first` come first, in that order); the Team tab's shortcode builder writes it and shows its preview and HTML. Elementor query ID `featured_team_members` for Posts/Loop widgets.
- **HTML structure and styling:** [docs/team-members.md](docs/team-members.md): the grid's markup, every attribute, the classes (`.hws-team-directory`, `.hws-team-card`, `.hws-team-member-media`, `-name`, `-position`, `-excerpt`, `-link`), the built-in CSS and how to style it in Elementor and HTML drafts.
- **Use (PHP, the read API):** `hws_team_members( [ 'featured_only' => false, 'category' => '', 'limit' => 0 ] )` returns published team members in the team page order (roles first), as data: `[ [ 'id', 'name', 'position', 'featured', 'excerpt', 'url', 'photo', 'photo_id', 'order', 'edit_url' ], ... ]`; `hws_team_enabled()`; `hws_team_page_url()` (the `/team/` archive); `hws_team_edit_url()` (the Team tab). Check `function_exists( 'hws_team_members' )` first.
- **Routing for skills:** HWS Base Tools is the one source for team work: the post type, its fields, the listing and the team page. Other plugins (SMP's Team page first) read `hws_team_members()` or place `[hws_team_members]`, report it and link to `hws_team_edit_url()` under Core's SourceBanner; they never store team members.
- **Shortcode breakdown:** the Team tab shows Core's shortcode breakdown for `[hws_team_members]` (every attribute, its default from the team page settings, examples). The grid's CSS prints only with the first list on a page.
- **Code:** `src/TeamMembers/TeamTab.php`, `src/TeamMembers/TeamMemberDirectory.php`, `src/TeamMembers/TeamPageSettings.php`, `src/TeamMembers/team-functions.php`

### Testimonials
- **Does:** one quote from a Testimonial (`testimonial` post type).
- **Use:** `[hws_testimonial_quote id="" number="1"]` (current Testimonial when `id` is empty); Elementor query ID `featured_testimonials`.
- **Code:** `src/Testimonials/TestimonialQuoteShortcode.php`

### Search (Hexa WP Core's one search)
- **Does:** one search for the whole site. `[hws_search]` is a search box with Type, Category, Tag and Author filters above any list of posts: on a category, tag, author, search or post type page it searches inside that page; on any other page (a homepage section) it searches what its `post_type`, `category`, `tag` and `author` attributes say. The list, the filter counts and the address refresh in place as visitors type or tick, without reloading, and the list dims under one spinner while it loads. `[hws_search_box]` is the header search: a magnifying glass that opens a field in place, or an always-open field; it goes to the search page and never opens a popup. Site search covers pages, posts and custom post types (what the Search settings cover once switched on).
- **Use:** `[hws_search]` directly above the list. The list is the Elementor Loop Grid, Posts or Archive Posts widget with the CSS class `hexa-listing-results`; a loop showing the page's own list (Source: Current Query) is found by itself. `[hws_search_box style="icon-reveal|field" placeholder="" accent="" label=""]` in the header.
- **Attributes:** every one optional and per box, listed with examples on Settings, Search: `style`, `filters`, `post_type`, `category`, `tag`, `author`, `placeholder`, `results_one`, `results_many`, `empty`, `clear`, `accent`, `border`, `radius`, `panel_bg`, `field_width`, `field_height`, `font_size`, `target`, `class`.
- **Style:** Settings, Search picks No styling, Default 1 (compact) or Default 2 (editorial) for the box and the header look; classes `hls-*`, custom properties `--hls-*` including the loader's.
- **Code:** `src/FrontendContent/SearchBoxFeature.php`, engine in `lib/hexa-wordpress-plugin-core/src/Search/`.
- **HTML structure and styling:** [docs/hws-search.md](docs/hws-search.md): the markup, states, classes, custom properties, loader and how to style it in Elementor and HTML drafts.

### Infinite scroll with a Load more fallback
- **Does:** a Loop Grid or Posts widget set to "Load on click" loads its next batch as its button comes into view; the button stays as the fallback. A page with `window.hexaFreezeAutoLoad = true` keeps its first batch.
- **Use:** give the widget the CSS class `hws-auto-load-more` (the older `smpi-auto-load-more` still works). The script prints only on pages whose Elementor output carries one of these classes.
- **Code:** `src/FrontendContent/SearchBoxFeature.php`

### Current year
- **Use:** `[current_year]` (legacy `[display_year]`). **Switch:** `enable_current_year_shortcode`.

### Footer text band
- **Does:** adds the saved footer text as a full-width band at the bottom of the theme footer, or at a chosen selector.
- **Switch:** `enable_footer_text_auto_injection`; template `hws_footer_text_template`, alignment `hws_footer_text_alignment`, targeted placement `hws_footer_text_targeted_*`; text from Website Settings `website_footer_text`.
- **Style:** `.hws-footer-inline-injection`, `.hws-footer-text--<template>`.
- **Code:** `src/FrontendContent/legacy-footer-text.php`

### Breadcrumbs
- **Does:** a breadcrumb bar ("Home » Section » Article") right under the site header, built from Rank Math breadcrumbs (a plain trail when Rank Math is off). Moved here from SMP Publication Integration 2.5.25.
- **Switch:** WP Admin → Settings → HWS Base Tools → Breadcrumbs (`options-general.php?page=hws-core-tools&tab=breadcrumbs`), option `hws_base_tools_breadcrumbs`. Off by default. Design `style` `bc-b1`…`bc-b6`, accent/background/text colour, font size, hide on the home page, hide on category archives, hide per post type, custom CSS.
- **Carry-over:** a site that had SMP's breadcrumbs switched on gets its SMP look (style, colours, size, hidden types and posts, CSS) copied once; a site that had them off stays off.
- **Use:** automatic under the header while on. `[hws_breadcrumbs style=""]` (and the old `[smp_breadcrumbs]`) places it manually; a visible manual bar stops the automatic one.
- **Style:** `.hws-breadcrumbs-band`, `.hws-breadcrumbs.smpi-bc-<style>`, `.smpi-breadcrumb-link`, `.smpi-breadcrumb-separator`, `.smpi-breadcrumb-current` (the old SMP classes stay so existing custom CSS keeps working); variables `--smpi-bc-accent`, `--smpi-bc-background`, `--smpi-bc-text`, `--smpi-bc-font-size`.
- **Code:** `src/Breadcrumbs/`

### 404 page
- **Does:** replaces the site's "page not found" page with a plain one ("Page not found", one sentence, a button to the homepage) between the site's own header and footer, with a real 404 status. Colours and fonts come from the site's Elementor global colours (primary, text) and fonts (primary, text).
- **Switch:** WP Admin → Settings → HWS Base Tools → 404 Page (`options-general.php?page=hws-core-tools&tab=404-page`), option `hws_base_tools_404_page`. Off by default. Design `plinth`, `divider` or `headline`; optional brand, text and background colour. The tab warns when Rank Math's redirect fallback sends missing pages elsewhere.
- **Style:** `.hws-404.hws-404--<design>`; variables `--brand-primary`, `--brand-ink`, `--brand-bg`, `--brand-muted`, `--font-heading`, `--font-body`. HTML in [docs/404-page.md](docs/404-page.md).
- **Code:** `src/NotFoundPage/`, `templates/404.php`, `assets/frontend/404-<design>.css`

### Page layout styling
- **Does:** a site-wide page layout style applied through body classes.
- **Switch:** `hws_page_layout_style`.
- **Style:** `body.hws-page-layout-styled.hws-page-layout-style-<style>`.
- **Code:** `src/PageLayoutStyling/PageLayoutFeature.php`

### Elementor helpers
- **Does:** a dynamic tag for a word-limited ACF value; cleanup of empty Social Icons (hides empty icons, opens external links in a new tab); the brand shortcodes above render inside any Elementor widget.
- **Use:** dynamic tag `hws-trimmed-acf-text`; Social Icons cleanup switch `enable_elementor_social_icon_cleanup`; custom query `query_featured_posts` (switch `enable_elementor_queries`).
- **Code:** `src/Elementor/TrimmedAcfTextTag.php`, `src/FrontendContent/legacy-elementor-social-icons.php`

### Maintenance mode
- **Does:** shows a maintenance page to visitors while logged-in admins see the site.
- **Switch:** `hws_maintenance_mode_enabled`; template `hws_maintenance_mode_template`.
- **Code:** `src/MaintenanceMode/`

### Editorial guards
- **Does:** requires a featured image of a minimum size before publishing, and allows public previews of drafts.
- **Switch:** `enable_required_featured_image` (`hws_required_featured_image_min_width`, `_min_height`, `_post_types`); `enable_public_draft_preview`.
- **Code:** `src/Editorial/`

### Backup plugin blocker
- **Does:** backups are made by the server with JetBackup, so a hardcoded list of backup plugins (`BackupPluginCatalog::plugins()`: All-in-One WP Migration and its extensions, UpdraftPlus and its add-ons, Duplicator and Duplicator Pro, WP STAGING, BackWPup, WPvivid, Backup Migration) and file manager plugins (WP File Manager, Advanced File Manager, Filester) is kept off the site: installing them (upload, plugin search or WP-CLI) fails, activating them is refused, an active copy is deactivated on the next admin visit, and their backup requests and scheduled backups are dropped. Every block is silent: an install fails with WordPress's generic "The package could not be installed." and nothing names the block. Installed folders and existing backup files are left alone (the Backups tab deletes old backups). The first activation defaults to on. Existing installations with no saved choice default to off on upgrade. Saved choices are preserved.
- **Switch:** WP Admin → Settings → HWS Base Tools → Backups (`options-general.php?page=hws-core-tools&tab=backups`) → Server makes daily backups toggle (`enable_backup_plugin_blocker`).
- **Code:** `src/Maintenance/BackupPluginBlocker.php`, list in `src/Maintenance/BackupPluginCatalog.php`

### Backup file scan
- **Does:** the Backups tab lists every backup and file manager plugin from the same list, with whether it is active, installed or absent, its backup folders, the file formats it writes and the backup files found. Each plugin's folders are scanned for its formats (for example WPvivid's `wpvividbackups` zips, WP STAGING's `.wpstg`, WP File Manager's `fm_backup`), and formats only one plugin writes (`.wpress`, `.daf`, `.wpstg`) are also found anywhere in wp-content and the site root. Found files can be deleted one by one, per plugin, or by the auto-cleanup.
- **Where:** WP Admin → Settings → HWS Base Tools → Backups (`options-general.php?page=hws-core-tools&tab=backups`).
- **Code:** `src/Maintenance/BackupFileScanner.php`, `src/Maintenance/legacy-backups.php`

### Rank Math schema switch
- **Does:** decides whether Rank Math prints its own schema block next to the Hexa plugins' shared `hexa-schema` block. Where it is off, Featured Image From URL's duplicate image block is removed too. Rank Math stays active for titles, descriptions and sitemaps.
- **Switch:** WP Admin → Settings → HWS Base Tools → SEO & Rank Math → Rank Math schema output (`hws_rank_math_schema_output`: `keep`, `hexa` default, `off`).
- **Code:** `src/SeoSettings/RankMathSchemaSetting.php` (Core: `Hexa\PluginCore\SchemaTools\RankMathSchemaControl`)

### Database optimization
- **Does:** cleans the database and maintains its tables without WP-Optimize or WP Sweep: revisions (keeps the newest N per post), auto-drafts, old trash, spam and trashed comments, pingbacks, trackbacks, expired transients, embed caches, leftover post/comment/user/term data and category links; optional review-first items (unapproved comments, all transients, duplicate custom fields, unused terms). Tables: each shows its owning plugin and that plugin's state; check, repair damaged, convert MyISAM to InnoDB and optimize per selection or in one click for all. Read-only reports: autoloaded options, leftover tables grouped by inactive or removed plugin, media attached to deleted posts. Rows are removed through WordPress delete functions; only this site's prefixed tables are touched.
- **Switch:** WP Admin → Settings → HWS Base Tools → Database Optimization (`options-general.php?page=hws-core-tools&tab=database-optimization`); retention ages in `hws_database_optimization_settings`.
- **Use:** `wp hws db-optimize scan [--format=json]`, `wp hws db-optimize clean [--items=revisions,autodrafts]`, `wp hws db-optimize tables [--operation=check|repair|convert|optimize|all] [--tables=...]`, `wp hws db-optimize run`. AJAX actions `hws_database_optimization_{overview,count,clean,tables,table,reports,settings}` (nonce `hws_database_optimization`).
- **Code:** `src/DatabaseOptimization/` (`CleanupTasks`, `TableMaintenance`, `TableOwners` with `data/table-owners.json.gz`, `DatabaseReport`, `DatabaseOptimizationModule`); UI on Core's `WpAdminComponents\TaskRunner`.

### Sitemaps and RSS feeds
- **Does:** lists every RSS feed (all posts, comments, each browsable content type, category, tag and author feeds, Rank Math Pro's podcast feed) and every XML sitemap (index, Rank Math Pro news and video sitemaps, each content type). Each one shows the server response in plain view (green ✓ for 200 OK, red ✗ for anything else, with the response time), a working ✓ or broken ✗, item count, published total, newest date and response time. Validate requests the address from the server and checks the HTTP status, content type, XML and required fields. Server response shows the headers and the start of the body. Advanced shows the feed's general (channel) fields and each item's fields, plus which fields each item has. Each feed has an Active switch: off answers 404 "This feed is turned off." and removes it from the page head. While comments are turned off on the site, the comments feeds (site-wide and each post's) are off automatically, their head links are removed, and the Comments row links to the Comments tab to turn comments back on. Settings: items per feed (site default, 5, 10, 20, 50, 100 or unlimited) and addresses per sitemap page (Rank Math's Links per sitemap). Caching: how long LiteSpeed keeps each feed or sitemap (its own setting, don't cache, 15 minutes to 1 week) and clearing them when a post is published, updated or unpublished (on by default; cleared quietly, so LiteSpeed shows no "Purge url" notice for each address). A plugin that controls feed caching itself (Hexa PR Wire Distributor's "Disable local RSS caching") is shown and the length choice is locked; others declare it with `hws_base_tools_feed_cache_owner`. Tools: clear cached sitemaps or feeds, refresh permalinks.
- **Switch:** two tabs: WP Admin → Settings → HWS Base Tools → Sitemaps (`options-general.php?page=hws-core-tools&tab=sitemaps`) and RSS Feeds (`options-general.php?page=hws-core-tools&tab=rss-feeds`). Turned-off feed keys in `hws_feeds_disabled`; settings in `hws_feed_sitemap_settings`; last check results in `hws_sitemap_feed_checks`. With comments turned off, only WordPress's own comments feeds are turned off; a plugin's own feed type on a single record (Hexa PR Wire outlet feeds) stays on.
- **Shortcode:** `[hws_rss_feeds]` lists the active feeds (icon, name, item count, address, copy button). Each feed has an ID shown on the RSS Feeds tab (`posts`, `comments`, a content type's name such as `press-release`, `categories`, `tags`, `authors`, `podcast`). Attributes: `only="posts,press-release"` (just these, in order; the only way to list categories, tags or authors), `exclude="comments"`, `hide="icon,title,url,count,copy"`, `style="none"`. A feed turned off drops out by itself.
- **HTML structure and styling:** [docs/rss-feeds.md](docs/rss-feeds.md): the `[hws_rss_feeds]` markup, classes (`.hws-rss-feeds`, `.hws-rss-feed--<id>`, `__icon`, `__title`, `__count`, `__url`, `__copy`), built-in CSS and how to style it in Elementor and HTML drafts.
- **Extend:** filters `hws_base_tools_feeds` and `hws_base_tools_sitemaps` add entries (`label`, `group`, `url`, optional `slug`, `example`, `toggle`, `match`, `total`, `latest`, `available`, `note`, `settings`); see `SitemapFeedRegistry`. AJAX `hws_sitemap_check`, `hws_sitemap_feed_toggle`.
- **Code:** `src/SitemapTools/` (`SitemapFeedRegistry`, `XmlInspector`, `FeedSwitches`, `FeedSitemapSettings`, `sitemaps-feeds-admin.php`).

### Code and shortcode displays
- **Does:** every code block and shortcode explanation in the admin uses Hexa WP Core's shared components: `CodeDisplay` (colour-coded HTML, CSS, PHP, JSON and shortcodes with a copy button) on the Founders, Team, Default Page Content, Maintenance Mode, Features and Configuration tabs and the login-masking debug page; `ShortcodeBreakdown` (shortcode, copy, every attribute with default and explanation) on the Founders, Team and RSS Feeds tabs.
- **Code:** Hexa WP Core `src/WpAdminComponents/CodeDisplay.php`, `src/ShortcodeRegistry/ShortcodeBreakdown.php`

### Extension points
- `hws_base_tools_feeds` / `hws_base_tools_sitemaps` (entries on the RSS Feeds and Sitemaps tabs), `hws_base_tools_shared_content_type_definitions` (add or change shared post types), `hws_base_tools_dashboard_tabs` / `hws_base_tools_dashboard_tab_groups` / `hws_base_tools_render_dashboard_tab` (dashboard tabs), `hws_base_tools_quick_start_profiles`, `hws_base_tools_litespeed_profiles`, `hws_base_tools_article_image_post_types`, `hws_acf_group_meta`, `hws_base_tools/login_mask_allowlist`.

## Asset loading

Rule: admin CSS and JS load only in the admin and only on the screens that use them; front-end CSS and JS load only on the front end and only where the feature is used. Nothing admin-only loads for visitors. How each feature is scoped, and how to check it, is in [docs/asset-loading.md](docs/asset-loading.md).

## Internals

Log viewers read bounded tails rather than whole files. The fatal-error viewer inspects at most 1 MiB and 500 lines per regular log file; the shared tail reader enforces its byte budget even while a log grows (`src/AdminDashboard/legacy-dashboard.php`).

Admin-only switches on the Features tab: admin bar for non-admins (`disable_non_admin_admin_bar`), SVG uploads, lowercase upload names, custom RSS feeds and tag feed limit, noindex for AMP and feeds, LiteSpeed JS combine, Rank Math sitemap cache, ACF source tracker, login masking (Settings → Masked Login), View As user impersonation (`enable_hws_user_impersonation`).

Auto-Update All Plugins (`enable_auto_update_plugins`) and Auto-Update All Themes (`enable_auto_update_themes`) load in every context, including WordPress background update runs and WP-CLI, so every plugin and theme updates automatically; plugins on GPL Vault's do-not-update list (`gplvault_blocked_plugins`) are skipped.

## Ownership

HWS Base Tools is the canonical owner of:

- The website's basic identity (company, person or neither, and its basics); see Site identity.
- The website's founders (one list; see Founders) and the team (see Team).
- Generic site pages (Contact). Publication standard pages belong to SMP.
- Website classification: News Outlet, Podcast Website, Personal Website, Company Website, e-Commerce Website, or Other.
- The optional primary entity selection consumed by profile and publication plugins.
- Shared custom post types: `team-member`, `testimonial`, and `services`.
- Brand assets, common shortcodes, site checks, maintenance tools, and WordPress admin cleanup.
- The Assets ACF group provides separate Brand and Banners galleries under HWS Website & Primary Entity settings.

The primary entity is optional. Sites that do not need a canonical person, organization, publication, or verified profile continue to work without one.

HWS does not own the `organization` post type or its fields; SFPF Person Profile Integration owns those structures. HWS Base Tools owns Knowledge Base and FAQ records. SMP Publication Integration owns Resources and contributes article features to Knowledge Base.

## Architecture

The canonical entry point is `hws-base-tools.php`. `initialization.php` remains a compatibility loader for older active-plugin records.

Namespaced implementation code lives under `src/`. Historical root files are compatibility adapters and are not destinations for new behavior.

Reusable cross-plugin behavior comes from the bundled Hexa WordPress Plugin Core:

- Dashboard tabs, collapsible cards, buttons, activity logs, and guarded AJAX.
- Custom post type, taxonomy, and ACF structure registration and settings UI.
- Canonical entity resolution and attached-user field inspection.
- FAQ normalization/rendering and schema document utilities.
- Plugin/Core update reporting, provisioning, cleanup, search, and system utilities.
- Persistent real-time checklists, WordPress operations, LiteSpeed setting
  profiles, and reusable field-value normalization.

See [docs/architecture.md](docs/architecture.md) and [HEXA_PLUGIN_CORE_LIBRARY.md](HEXA_PLUGIN_CORE_LIBRARY.md).

## Dashboard

The HWS dashboard includes:

- A profile-driven Quick Start master checklist with individual and safe batch
  execution, resume/retry state, rollback snapshots, and before/after reporting.
- A separate Review Center for deletion candidates that must be approved one at
  a time, including complete comment removal.
- A dedicated LiteSpeed checklist with Compatibility, Safe Baseline, Editorial,
  and Aggressive Test-First profiles.
- Website and Primary Entity settings.
- Custom Post Types and ACF structure controls.
- Plugins, themes, updates, backups, cleanup, and system checks.
- Brand Assets, Footer Text, UI Cleanup, and Site Structure tools.
- Sitemaps and RSS Feeds tabs (every sitemap and feed with health checks; feeds have on/off switches), Search Display, Search Behavior, Features, and Shortcodes. Every Search tab section saves on its own as you change it (text after you stop typing) and reports Saved or Not saved with the reason in the shared Core notice.
- Featured image publication requirements for selected public content types, with optional minimum dimensions and one-time migration from Require Featured Image.
- A generic reading-progress feature with an entire-site override, front-page and public post-type targeting, five visual designs, live previews, and the shared Hexa WP Core color picker.
- Elementor query IDs and a configurable trimmed ACF text dynamic tag for native Loop Grid documents.
- An Elementor Pro display condition for safe GET parameter comparisons, including the `hws_request_parameter` condition used by URL-driven elements.
- Brand Templates for safe WordPress fallbacks and native Elementor Theme Builder imports.
- Default Page Content styling with six exact visual designs, an explicit No Style option, and an inspectable template/CSS view.
- Full Site Maintenance Mode with five exact response templates, administrator bypass, proper public 503/Retry-After/noindex handling, REST/XML-RPC protection, and a live enable/disable checklist.
- A default-off administrator-only View As User feature that opens an isolated virtual user session in a separate tab, keeps the administrator login intact, and displays a persistent red exit banner. The toolbar search starts it from any page, and the session survives refusal pages until it is ended.

Dashboard navigation and asynchronous tab loading use Hexa WP Core. Operational actions report progress without requiring full page refreshes.

See [Quick Start and Review Center](docs/quick-start.md), [LiteSpeed Profiles](docs/litespeed.md), and the [HWS Bootstrap URL](docs/bootstrap-installer.md).

## Brand Templates

Open **Settings > HWS Core Tools > Brand Templates** to opt into default Author, Page, Single Post, Category, or Tag behavior. All switches are disabled by default.

- `author.php`, `page.php`, `category.php`, and `tag.php` are plugin-owned fallbacks.
- Page and Single Post content-style switches are separately scoped and optional.
- Elementor imports use native containers, dynamic tags, current-query archive widgets, global Kit tokens, responsive controls, and Rank Math breadcrumbs.
- The default Page import excludes the front page.
- Matching Theme Builder conditions are treated as conflicts. HWS never overwrites or deactivates another template automatically.
- Managed imports are idempotent, backed up before replacement or activation changes, and expose a restore action.
- If a matching Elementor document is active, the PHP fallback yields to Elementor.

## Primary Entity

HWS stores `hws_site_type` (the primary website type), `hws_site_types_secondary` and the optional `hws_primary_entity` record. New sites remain unclassified until a website type is deliberately selected. The optional primary entity source is:

- A WordPress user.

The entity panel shows the selected author, semantic type, public/edit links, WordPress identity values, and available profile data. SFPF, SMC, SMP Publication, and Verified Profiles consume this canonical selection while retaining plugin-owned entity relationships and read-only legacy fallbacks for migration.

## Custom Post Types

Every HWS-owned type is registered through `Hexa\PluginCore\ContentTypes`. The WordPress post-type key is immutable to protect existing content. Administrators may edit:

- Public rewrite slug.
- Singular label.
- Plural label.
- Related ACF structure toggles.

Each type and field structure is closed by default in the dashboard and includes an exact ownership and field breakdown.

## Key Shortcodes

| Shortcode | Purpose |
| --- | --- |
| `[hws_search]` | Search box with filters above any list of posts. |
| `[hws_search_box]` | Header search box: magnifying glass that opens in place, or a field. |
| `[site_logo key="logo" size="medium"]` | Render a configured brand image. |
| `[site_logo key="logo_text" width="180"]` | Constrain a logo without changing its aspect ratio. |
| `[hws_team_members]` | Render the HWS Team Member directory. |
| `[hws_publication_founders]` | The founders section (alias `[smpi_founders]`). |
| `[hws_testimonial_quote]` | Return a quote from the current or specified Testimonial. |
| `[website_content id="..."]` | Read a configured Website Settings value. |
| `[website_url]` | Return the site URL. |
| `[current_year]` | Return the current year. |

Legacy `[founder]` and `[company]` compatibility remains available, but profile-specific behavior belongs to the corresponding profile plugin.

## Requirements

| Requirement | Minimum |
| --- | --- |
| WordPress | 6.0 |
| PHP | 8.1 |
| Hexa WP Core bundle | 3.28.1 |

Custom fields use Hexa WP Core. Individual operational panels may require the plugin they inspect, such as LiteSpeed Cache or Rank Math.

## Installation

Install the repository as `wp-content/plugins/hws-base-tools`, activate `hws-base-tools.php`, and open **Settings > HWS Core Tools**. Existing installs activated through `initialization.php` are migrated by the compatibility bootstrap. Prepared sites can also use the secure administrator bootstrap URL documented above to download the canonical GitHub package without a manual ZIP workflow.

## Development

Run the complete static, unit, architecture, Core-integrity and PHP-lint suite only as a standalone PHP CLI process from the plugin directory. Do not load this runner through WordPress or WP-CLI. Its test doubles redeclare WordPress functions and terminate that process.

```bash
php tests/run.php
```

The bundled Core `VERSION`, `PACKAGE_HASH`, executable source, and root `HEXA_PLUGIN_CORE_LIBRARY.md` must match the canonical Core repository exactly.

## Changelog

### 13.75.3
- Serve ready-made 400px and 570px WebP story photos directly in Elementor card HTML, plus 72px WebP photos in the compact profile grid. Remove the card lookup and client-side sizing while preserving opted-in hero and byline avatar delivery.

### 13.74.14
- Add per-shortcode article-body progress with `target` and optional `offset_target` CSS selectors. Existing page progress remains unchanged.

### 13.74.12
- Fix featured-image hero aspect boxes and full-width links in Elementor optimized Image markup while preserving legacy widget containers and portrait/square fallbacks.

### 13.64.0
- The Backups tab lists every backup and file manager plugin with its install state, backup folders, formats and backup files found, and scans each plugin's folders for each of its formats (WPvivid backups in `wpvividbackups` were missed before).

### 13.63.2
- The backup plugin blocker on the Backups tab is now one small toggle labeled "Server makes daily backups", on by default for new installs and updates.

### 13.63.1
- Block Backup and File Manager Plugins moved from Features to the top of the Backups tab.

### 13.63.0
- Bundles Hexa WP Core 3.55.0: the dashboard sidebar has a search box at the top that filters its sections as you type.

### 13.62.0
- Block Backup Plugins now also blocks Duplicator, Duplicator Pro, WP STAGING, BackWPup, WPvivid, Backup Migration, UpdraftPlus add-ons and the file manager plugins WP File Manager, Advanced File Manager and Filester.

### 13.61.1
- Block Backup Plugins is now fully silent: a blocked install shows only WordPress's generic failure text.

### 13.61.0
- Added **Block Backup Plugins** under Features (default off): All-in-One WP Migration and UpdraftPlus can no longer be installed or activated, an active copy is turned off, and their backups stop.

### 13.59.3
- Prevent WordPress from regenerating the old responsive candidate list on measured card images, and discard stale candidates before delivery. This keeps the browser on the bounded rendition instead of overriding it with the original.

### 13.59.2
- Apply measured delivery to all card-sized loop photos, including landscape-classified local imports whose supplied srcset describes an oversized source. Resolve the original attachment for sharp renditions without serving it directly.

### 13.59.1
- Deliver external or unresponsive loop photos through measured, cached image renditions capped at twice the rendered slot; resize Post Info author avatars to twice their configured box instead of the fixed 96px source. Layouts and source records stay unchanged.

### 13.58.6

- Other plugins' sitemaps on the Sitemaps tab keep their colored status tags and dots; only the text is dimmed.

### 13.58.3

- Form protection: the Advanced fields (fill time, log retention) were stripped from the 13.58.1 screen, so Save did nothing. They render again and saving works (checked in a real browser).

### 13.58.1

- Form protection screen redesigned: a status list at the top (✅/❌ per check, missing keys called out), the master switch, each check with a plain explanation, the bot check as three choices (Turnstile recommended, reCAPTCHA fallback only, off) showing only the chosen provider's keys, and fill time and log retention under Advanced. Settings and saving are unchanged.

### 13.58.0

- Sitemaps: each HWS plugin now declares the sitemaps it owns (Hexa WP Core 3.51.0). The Sitemaps tab shows other plugins' sitemaps in grayed, read-only groups with their full state and a link to that plugin's own Sitemaps settings. Base Tools declares its own in `src/Sitemaps/SitemapTypes.php`.

### 13.56.3

- Instant Indexing: "Latest sends" has a Load more button that adds the next 20 sends without reloading the page.

### 13.56.2

- Every page and sitemap address on the Sitemaps, Search Console and Instant Indexing tabs is a link that opens in a new tab, with a ↗ arrow.

### 13.56.1

- Search Console checklist buttons look greyed out until something is ticked.

### 13.56.0

- Search Console tab: one sitemap checklist replaces "Sitemaps in Google". It lists every sitemap the site has and every sitemap Google holds, each tagged Recommended or not and with its Google state, with Submit to Google and Remove from Google for the ticked ones (`wp hws search-console submit-urls|remove-urls --urls=...`).

### 13.55.1

- Hidden sitemaps show only their name, address and buttons, without the conditions box or repeated warnings.

### 13.55.0

- Sitemaps tab: builder templates, theme parts and shop internals (for example Elementor's template sitemap) now sit in a collapsed "Hidden: usually junk" list, with one button to turn them all off in Rank Math and a button on each to move it back to the main list. Bundles Hexa WP Core 3.49.0.

### 13.54.9

- Display Conditions now sits under Pages & Layout instead of its own More group.

### 13.54.8

- Reorganized the settings sidebar into clear groups: Overview, Brand & People, Pages & Layout, Content, SEO & Indexing, Speed, Site Health, Security and Advanced. The old 17-item Operations group is gone.

### 13.54.7

- Includes native homepage, category, tag and search layout ownership.

### 13.54.0
- Added Featured Image Orientation: landscape-first heroes with a portrait and square fallback, switched per front page and content type single page. Bundles Hexa WP Core 3.48.2.

### 13.53.2
- Added verification support for Cloudflare's exact official always-pass development key pair, whose documented response uses example.com with no action. Real widget keys retain strict host/action validation.
- Preserved the original turnstile rejection reason for failed server verification. Bundles Hexa WP Core 3.48.2.

### 13.53.1
- Fixed Elementor's cached documents dropping protection JavaScript: register cached handles early, render protected form widgets dynamically and clear Elementor's markup cache through its public API when protection settings change.
- Addresses a reproduced failure on the live private Elementor acceptance fixture; 136 unit checks pass. Bundles Hexa WP Core 3.48.2.

### 13.53.0
- Added independent two-field honeypots, signed fill-time and per-header validation switches across all four native form integrations.
- Added mutually exclusive Turnstile / invisible reCAPTCHA v3 with protected secrets, host/action verification and configurable score threshold.
- Kept the Form protection tab working with plain single-column controls and expanded status/set CLI commands and reason logs. Missing Accept-Language is a non-blocking signal.
- Added 132 passing unit checks and private Elementor acceptance fixtures with no notification actions. Bundles Hexa WP Core 3.48.2.


### 13.48.6
- Card photos: the boxed container width is read from the current document's saved element tree, so it also applies when Elementor's element cache renders list widgets after their containers.

### 13.48.5
- Card photos: the boxed container width now reaches the card `sizes` (Elementor widgets have no parent link, so it is tracked while containers render); cards no longer declare a full-screen-based slot.
- Card photos: loop cards offer no copy wider than 768px, so sharp screens never download 1024-2048px files for a card.

### 13.48.2
- Stop Elementor taxonomy-filter cleanup from refreshing the old loop and adding duplicate history entries during page teardown.
- Keep ordinary user filter updates enabled; add a lifecycle regression.

### 13.48.1
- Render restored history entries without Turbo metadata through a normal Turbo replace visit, keeping destination content aligned with the URL.
- Add a browser regression for empty-state history restoration.

### 13.48.0
- Allow eligible same-origin GET search/filter forms through Turbo; keep POST and opt-out forms native.
- Morph with Turbo while permanent media stays connected, preserving iframe browsing contexts.
- Reattach retained Elementor document roots after lifecycle cleanup.
- Bundle Hexa WP Core 3.47.1.

### 13.47.0

- Added: opt-in AJAX Navigation built on locally bundled Turbo Drive 8.0.23, with a Core settings tab, excluded paths, safe normal-load fallbacks, ordered page assets, synchronized metadata and Elementor Core/Pro lifecycle handling.
- Added: permanent element support, page lifecycle events, gtag/GTM hooks without duplicate page views, and protection against competing podcast-player navigation.
- Verified: direct and swapped page types, widget behavior, history and scroll, permanent state, asset ordering, PHP guards and LiteSpeed JS/CSS minification. Known reCAPTCHA and Google report-only console conditions are documented and accepted by the parent; real GA4 delivery is outside acceptance scope.
- Bundles Hexa WP Core 3.47.0. AJAX Navigation remains off by default and is installed off on podcast.michaelperes.com.

### 13.46.1

- Added: Stripe Checkout can charge a set amount (with currency, name and, for a subscription, monthly or yearly) instead of a saved Stripe price, for prices that differ per person such as a council member's own price.

### 13.46.0

- Added: Payments tab with one Stripe connection (off by default) for every HWS plugin that takes payments: three keys with setup steps and a Test key button, Checkout sessions, and signature-checked webhook events. Bundles Hexa WP Core 3.47.0, which adds API key fields and the general key test.

### 13.45.29

- Fixed: Save Website Type on the Website Profile panel returned "AJAX error" and saved nothing, because the save request did not load the website type functions. It now loads them, so the primary and secondary website types save from the dashboard.

### 13.45.28

- Hexa Motion Graphics, the motion art widget the website design guidelines use, is on the optional plugin list, so the plugin checks and checklist show it instead of "not on any list".

### 13.45.27

- A site now has one primary website type plus any number of secondary ones, set on the Website Profile panel or with `--secondary-site-types`; Hexa PR Wire Distributor and Verified Profiles are new website types, so every HWS website guideline layer is a selectable type.
- WP-Optimize, WP-Sweep and WP User Avatars moved to the red flag (remove) list: Base Tools' Database Optimization replaces the first two, Simple Local Avatars the third. The dashboard reads the same one red flag list.

### 13.45.26

- With comments turned off, a plugin's own feed asked for on a single record (Hexa PR Wire's outlet feeds, `?feed=rss_publication&publication=<slug>`) is no longer mistaken for a comments feed and turned off; only WordPress's own comments feeds are.

### 13.45.25
- Make the thin reading-progress glow optional and off by default, with a per-site setting and matching previews. Other designs are unchanged.

### 13.45.24

- The public email never falls back to the WordPress admin email: with none saved, pages show info@ and the site's own domain.

### 13.45.17
- Separate parent networks from service providers in Website Identity and the generic Parent Network template, without inferring ownership or operation. Bundles Hexa WP Core 3.46.2.

### 13.45.16

- New standard page: Cookie Policy (`cookie-policy`), with default text on which cookies the site uses and how to control them, linking to the Privacy Policy.

### 13.45.15

- Feeds and sitemaps cleared automatically when a post is published or updated (and after image backfills) are cleared quietly, so admins no longer get a LiteSpeed "Purge url" notice for every feed address. Clears an admin starts from the Sitemaps and RSS Feeds tabs still confirm.

### 13.45.14

- The Founding Date page shows only the founding date and place; the founders sentence is removed.

### 13.45.13

- Images in a `hws-eager` widget also carry `data-no-lazy="1"`, so LiteSpeed Cache skips every one of them even when its parent-class exclusion only covers part of the widget.

### 13.45.12

- Quick Start's plugin-stack check lists SMP Verified Profiles as optional and no longer reports it as missing when it is not installed (SMP runs without it).

### 13.45.11

- `hws-lead-first-page` clears the widget's saved display settings (Elementor's own reset) after dropping the alternate templates, so the lead story really is left out of the second and later batches.

### 13.45.10

- The `hws-lead-first-page` Loop Grid class now works: the page number is read without building the widget's display settings first, so the lead story is dropped on the second and later batches.

### 13.45.9

- `[hws_rss_feeds]` addresses break after each path slash, not after the two slashes of `https://`.

### 13.45.8

- Photos on the first screen can skip lazy loading: add the CSS class `hws-eager` to the Elementor widget that draws them (or holds the shortcode that does) and its images load at once, the first with high priority. Details in `docs/first-screen-images.md`.

### 13.45.7

- A Loop Grid whose first story uses an alternate (lead story) template no longer repeats the lead on every "Load more" or infinite-scroll batch: add the CSS class `hws-lead-first-page` to the Loop Grid and only the first batch has the lead. Details in `docs/loop-lead-first-page.md`.

### 13.45.6

- `[hws_rss_feeds]` rows: the address can wrap after each slash, a count of one carries `is-one` so a page can say "1 post", and `icon="solid"` draws the filled feed glyph (the outlined one stays the default).

### 13.45.5

- `[hws_rss_feeds only="categories"]` (and `only="tags"`) lists one feed per category or tag that has posts, a parent followed by its own sub-categories (those rows carry `is-child`), instead of one example row.

### 13.45.4

- `[hws_site]` takes `index="0"`, `index="1"` and so on to print one entry of a list (one parent organization, one founder) on its own, so a page can lay the entries out separately.

### 13.45.3

- The "Skip to content" link now lands on the page content on pages with an Elementor Pro header.

### 13.45.2

- Founding city and headquarters city always link to their Wikipedia page in a new tab, on the Founding Date, Headquarters and About pages and wherever `[hws_site]` prints them.

### 13.45.0
- Add administrator-only Elementor Pro WOFF/WOFF2 CLI imports, preserving variable font axes with a file-scoped upload exception.

### 13.43.0

- One login logo source for the login screen, the dashboard and WP-CLI: Logo with text, then Logo, then the Site Icon. The dashboard now says which one is used and whether the feature is on. `wp hws brand login on|off|get` switches it and reads it back.

### 13.42.0

- Brand Assets has a Logo 1:1 artistic slot for a square logo with artistic brand depth; the command line refuses a non-square image for it.

### 13.41.0

- Brand Assets has a Default featured image slot (1200x630). While it holds an image, any post without its own featured image shows it on the site; nothing is saved to posts and an empty slot changes nothing.

### 13.40.8

- Accept standard boolean values for the founders CLI switch, rejecting unknown values without saving.
- Return parent organization names and URLs as matching ordered lists; normalize pipe/newline input and keep URL lists editable and renderable.

### 13.40.5

- Fatal-error viewers now read a bounded 1 MiB tail, capped at 500 lines, so large or growing logs cannot be loaded into PHP memory in full.

### 13.40.3

- `wp hws brand favicon` saves the Brand Assets favicon as its own field and confirms it, and `get` reads it back; the branding group's other settings are no longer rewritten.

### 13.40.2

- Team members list: `photo_size` picks the photo file (default `medium_large`), and every photo carries a sizes hint for its column width, so the browser loads the smallest file that fills the card.

### 13.40.1

- Card photos: the browser-chosen size hint (auto) is set only on natively lazy images, so script-lazy or eager cards no longer download the full original.

### 13.40.0

- Add a proportional 600px card photo rendition and responsive Elementor card image slot declarations, including optimizer-added lazy loading.
- Team Member profiles no longer reserve `/team/` as an archive, preserving the real Team landing page.

### 13.36.0

- Founders tab: the section title offers suggestions (Founders, Co-Founders, Executives, Leadership, Owners, Publishers, Our team) and still takes any text. `wp hws founders get|set` reads or sets it, the founders in order (`--users`), their titles (`--titles`) and the on/off switch (`--enabled`) from the command line.

### 13.35.1

- Several parent organizations read "A, B and C". An address that is only the headquarters city is not shown twice. Privacy Policy says where the company is based.

### 13.35.0

- New `[hws_page_updated]` shortcode; Privacy Policy and Terms of Use show their last-updated date.

### 13.34.2

- `wp hws identity set` also saves the group entry the Website Identity form reads, so saved values show; the website address is passed as `--website` (WP-CLI keeps `--url` for itself).

### 13.34.1

- `wp hws identity` loads the site type list itself, so `--site-type` works from the command line.

### 13.34.0

- Site setup commands: `wp hws identity get|set` saves the Website Identity and site type, `wp hws brand get` reads every Brand Assets slot, favicon and site icon, `wp hws brand set` saves a Brand Assets slot from an attachment or image file, and `wp hws brand favicon` makes the favicon and site icon from a slot. Parent organizations take several entries, one per line.

### 13.33.1

- Apply template on a page built with Elementor now shows the default text: the page leaves Elementor's builder mode, and its Elementor design stays saved (Hexa WP Core 3.44.1).

### 13.33.0

- About, Founders, Team and Contact are custom-design pages (Hexa WP Core 3.44.0): still found, linked and placed under About, but created as empty drafts and never filled with the default text; the site redesign builds their design. New founder profile pages also wait as drafts.
- `[hws_faqs]...[/hws_faqs]` turns the questions inside (a heading, then its answer) into a minimalist list that opens on click, in the site's own fonts and colors. The FAQs page uses it.

### 13.32.0

- Pages tab (Hexa WP Core 3.43.0): the shortcode list is a clear table per group (Detail, Current value, Shortcode), with a Copy button on every shortcode.

### 13.31.1

- Pages tab (Hexa WP Core 3.42.1): Edit page and View show a side arrow, as they open in a new tab.

### 13.31.0

- Pages tab (Hexa WP Core 3.42.0): Founders, Founding Date, Headquarters and Parent Network do not apply to a website that represents a person. On such a site they are greyed out with a note and a link to Website Identity, cannot be switched on, and are not created. A page switched off says it is not part of the site.

### 13.30.1

- Pages tab (Hexa WP Core 3.41.1): Contact, Privacy Policy, Terms of Use, Accessibility, FAQs and RSS Feed are listed as "Essential pages" instead of "Other pages".

### 13.30.0

- `[hws_site field="..."]` prints a detail of whatever the site represents in Website Identity (a company, a person, or the website itself, falling back to its own name, address, email and tagline). `[hws_company]` still works as the older name. A list (founders, parent companies) reads as plain English, "A and B" or "A, B and C", unless `sep="..."` sets a separator; `index="0"`, `index="1"` and so on print one entry of the list on its own. Every default page text uses `[hws_site]`, and the Pages tab is now "Site pages", listing only the details that apply to this site.

### 13.29.0

- Pages tab (Hexa WP Core 3.41.0): each company page has an on/off switch, one status, its missing details named, and one Edit page or Create page button; Page details holds the linked page, View, Apply template, Delete, the details used, the default content and what goes into the page. Pages that are off are skipped by `wp hws-pages ensure`.

### 13.28.1

- Pages tab (Hexa WP Core 3.40.1): Page details is an expand/collapse again, rows line up, and the shortcode list is collapsed until opened.

### 13.28.0

- Company page default texts rewritten for any company website: no repeated title headings, full Privacy Policy (who is responsible, sharing, cookies, retention, rights, children) and Terms of Use (links, liability, governing law), a fuller FAQ, a new Contact text, and fallbacks so Founders and Team never print an empty page. Fixes the Mission Statement link that printed nothing.
- Pages tab (Hexa WP Core 3.40.0): a shortcode reference at the top lists every company detail shortcode with its current value, and each page's Details shows the details it uses, with a missing-details tag on the row.

### 13.27.0

- Pages tab (Hexa WP Core 3.39.0): pages in sections (About and its pages, then Other pages), no indentation, a Details button per page, one intro instead of two.
- Company page wording keeps the styles of shortcodes it contains (the Founders page's cards printed their CSS as text).

### 13.26.1

- Pages tab (Hexa WP Core 3.38.1): the template box is labelled "What goes into the page" and explains that its line prints the Default page content.

### 13.26.0

- Pages tab redesigned (Hexa WP Core 3.38.0): one row per company page, pages under About indented under it, and one Page details expander with the page's facts, default content and template. The menu section is only on the Menu Tools tab now.

### 13.25.0

- Bundles Hexa WP Core 3.37.0: a page in the trash shows as not set, with Create.

### 13.24.2

- Pages tab: describes all company pages Base Tools now owns and that pages under About are placed automatically.

### 13.24.1

- Company pages link the live page when a site has both a live and a draft copy (a live `privacy-policy-2` over a draft `privacy-policy`), and also find Contact at `contact-us` (Hexa WP Core 3.36.1).

### 13.24.0

- The company pages any website has now live here, each under its parent: About with Mission Statement, Founders and a profile page per founder, Founding Date, Headquarters, Logo, Parent Network and Team; plus Contact, Privacy Policy, Terms of Use, Accessibility, FAQs and RSS Feed. Existing pages are kept and moved, with their old addresses redirecting (Hexa WP Core 3.36.0).

### 13.23.0

- New 404 Page section in the sidebar (Site & Brand): a plain "Page not found" page in the site's colours and fonts, three designs, switched off by default.

### 13.22.1

- Open every hidden admin access message link in a new tab, and link both HexaTiger and Hexa Cloud Services in the closing sentence.

### 13.22.0

- New Breadcrumbs section in the sidebar (Site & Brand): the breadcrumb bar under the header moved here from SMP Publication Integration, switched off by default. A site that had SMP breadcrumbs on keeps its look; every other site shows nothing until it is switched on.

### 13.21.2

- Bundles Hexa WP Core 3.34.2: after Core copies itself into every Hexa plugin on a site, it loads the home page once and puts every copy back if the site stopped loading.

### 13.21.1

- Add Hexa Cloud Services and HexaTiger website links to the hidden admin access message, plus WhatsApp support at +1 415-212-9449. Keep the domain-specific email subject, HTTP 404 and no-cache behavior. Bundles Hexa WP Core 3.34.1.

### 13.21.0

- Safe startup: Website Identity and the Primary Entity lookup (used by Founders) return stored values before ACF has started, so an early caller cannot crash the admin (cause of the 2026-10-22 17:16 UTC crash).
- Asset loading: the auto load-more script prints only on pages with a marked list; the Team grid CSS only with a team list. Rule and checks in docs/asset-loading.md.
- Headquarters and Logo are Base Tools company pages like Contact (page type, smart template, page link); `hws_base_tools_linked_page()`.
- Missing company facts notice, fed by `hws_base_tools_pages_in_use`.
- Team tab: shortcode breakdown.
- Hexa WP Core 3.33.0.

### 13.20.0

- Founders: own definition and Founders tab (moved from SMP's Founders tab); `[hws_publication_founders]` with alias `[smpi_founders]`; read API `hws_publication_founders()`; Primary Entity person marked as a founder is included automatically, a company never is. Website Identity's founders picker folded into it. Her Forward carried over: Michael Peres, "Founder & Publisher".
- Team read API: `hws_team_members()`, `hws_team_enabled()`, `hws_team_page_url()`, `hws_team_edit_url()`.
- Every admin code and shortcode display now uses Hexa WP Core's CodeDisplay and ShortcodeBreakdown.
- Hexa WP Core 3.32.0.

### 13.19.0

- Website & Primary Entity: new Website Identity form, "This website represents: a company / a person / neither", each with its own basics; read API `hws_site_identity()` and `[hws_site_identity]`. The older Website Settings panel is relabeled as superseded and kept.
- Pages tab keeps only Contact; Terms of Use, Privacy Policy, Brand Assets, Headquarters and FAQs moved to SMP Publication Integration 2.5.17.
- Hexa WP Core 3.31.0: SourceBanner, and native fields honor wrapper classes.

### 13.18.2

- Hexa WP Core 3.30.4: an Elementor loop that shows the page's own results (Current Query loops and archive post lists) is narrowed by the search without the `hexa-listing-results` class; filter controls (checkboxes, ranges, menus) are styled in every look; the browser's own clear button no longer doubles the search field's clear button.

### 13.18.1

- Team tab: every Layout and Design choice shows a real sample of the team list with the plugin's own front-end styling; the HTML structure shows the wrapper with one person.

### 13.18.0

- Team: "Roles shown first" setting and `roles_first` attribute on `[hws_team_members]`: people whose position is listed (default Founder, Co-Founder, CEO, President, COO, CTO) come first in that order, everyone else after.

### 13.17.1

- One search for the whole site, built on Hexa WP Core 3.30.2's new single search: `[hws_search]` (box above any list, now also on ordinary pages with `post_type`, `category`, `tag`, `author`) and `[hws_search_box]` (header: magnifying glass that opens a field in place, or a field; never a popup). Every search refreshes in place with one loader: the list dims and a spinner shows. The old separate search code is gone; the old shortcode names `[hws_listing_search]` and `[hexa_search]` (header) are retired: pages using them switch to `[hws_search]` and `[hws_search_box]`.

### 13.17.0

- New Team tab: one switch for the Team Member post type, its fields and the `[hws_team_members]` listing grid, team page defaults, and a shortcode builder with live preview and the exact HTML. The team directory moved here from the Features tab.
- `[hws_team_members]` gains `design="none"` (same markup, no plugin styling) and `data-layout` / `data-columns` on the wrapper; attributes left out use the team page settings. Markup reference: `docs/team-members.md`.

### 13.16.9

- New `[hws_rss_feeds]` shortcode listing the active RSS feeds, with `only`, `exclude`, `hide` and `style` attributes. Every feed has an ID, shown next to its name on the RSS Feeds tab, which also explains the shortcode.

### 13.16.8

- Masked Login: settings and status are one column instead of two side by side.

### 13.16.7

- RSS Feeds and Sitemaps: new Settings section (items per feed, from site default to unlimited; addresses per sitemap page) and Caching section (how long LiteSpeed keeps them; clear when a post is published, updated or unpublished). Saves as you change it. Replaces the Never cache sitemaps switch with a Don't cache choice.

### 13.16.6

- Settings, Search: the `[hws_search]` attribute list is now compact rows grouped into Look, Content and Advanced; click an example to copy it.

### 13.16.5

- `[hws_search]` takes every setting as an attribute: style (none, default-1, default-2), filters, placeholder, results_one, results_many, empty, clear, accent, border, radius, panel_bg, field_width, field_height, font_size, target, class. Look attributes apply to that one box only. Settings, Search lists them all at the top of the search box section.

### 13.16.4

- Sitemaps and RSS Feeds: each row shows the server response in plain view, a green check for 200 OK or a red X for anything else, with the response time. The Server response dropdown keeps the full details.

### 13.16.3

- RSS Feeds: when comments are turned off on the site, the comments feeds (site-wide and each post's) are off automatically and drop out of the page head. The Comments row says why and links to the Comments tab to turn comments back on.

### 13.16.2

- Settings, Search: removed the leftover "Five-Plugin Search Criteria Audit" research panel.

### 13.16.1

- Sitemaps & Feeds is now two tabs: Sitemaps and RSS Feeds. Each has its own checks and tools; Never cache sitemaps stays on Sitemaps.

### 13.16.0

- New Sitemaps & Feeds tab (replaces Sitemaps): every RSS feed and sitemap with a working or broken mark, Validate, server response, advanced field view, item counts and newest date. Feeds have an Active switch. Includes Rank Math Pro's news and video sitemaps and podcast feed. Other plugins add their own through `hws_base_tools_feeds` and `hws_base_tools_sitemaps`.

### 13.15.4

- Settings, Search: no Save buttons. Every section saves as you change it and shows Saved or Not saved (with the reason) in the shared notice bar. Fixes the search box look choice, which never saved.

### 13.15.3

- Search settings: plain Save buttons that read Saving… while they work (no icon), and plain save messages.

### 13.15.2

- Settings, Search: each look (No styling, Default 1, Default 2) shows a live preview of the real search box under it. Bundles Core 3.29.8.

### 13.15.1

- The number of ticked options now shows on each filter button (it was drawn white on white). Bundles Core 3.29.7.

### 13.15.0

- The search box with filters is now `[hws_search]` and the plain header search box `[hws_search_box]`; the former names `[hws_listing_search]` and `[hexa_search]` keep working.

### 13.14.2

- The Search settings screens are one plain column: options stacked under short headings, no side-by-side card grids.

### 13.14.1

- The search box keeps its look on themes whose own field and checkbox styles used to reshape it; restyle it with the --hls-* settings. Bundles Core 3.29.6.

### 13.14.0

- Settings, Search: choose the search box's look above lists (No styling, Default 1 compact, Default 2 editorial); site CSS always wins. Shortcode attribute `style` overrides it per box. Bundles Core 3.29.5.

### 13.13.2

- A filter list opened near the right edge of the screen opens leftward so it stays on screen. Bundles Core 3.29.4.

### 13.13.1

- The listing search box keeps its look and live updates on sites where another plugin renders page content in the background first. Bundles Core 3.29.3.

### 13.13.0

- `[hws_listing_search]`: search and filters inside category, tag, author, search and any listing page, refreshed in place with counts.
- Infinite scroll with a Load more fallback moves here from Scale My Publication (`hws-auto-load-more`, `smpi-auto-load-more`).
- The JetEngine search bridge is removed. Bundles Core 3.29.2.

### 13.12.3

- Restore the public Hexa contact message on the hidden admin address, retaining HTTP 404 and uncached responses. Add a support email link with the site's canonical domain and "Login URL Request" in the subject.

### 13.12.2

- Add a reusable inline reading-progress shortcode for article facts and contents cards, synchronized with the existing top bar and its page scope.

### 13.12.1

- Bundles Hexa WordPress Plugin Core 3.28.1: the Profile page for non-administrators also drops staff plugins' contact fields and their footer scripts (Rank Math's Twitter, Facebook and extra-link fields and its "Rank Math SEO" heading).

### 13.12.0

- Staff business never reaches users below administrator. Two new UI Cleanup switches, on by default: "Plugin Notices for Non-Administrators" (only WordPress, Hexa, HWS, ACF and avatar notices reach them; Rank Math notices and donation banners never do) and "Profile Page for Non-Administrators" (no Personal Options, Application Passwords, or staff plugins' sections such as Rank Math SEO and Elementor AI). Both remove the other plugins' hooks at the source through Core's client-facing plugin list.
- "Additional User Profile Fields" is staff-only: users below administrator do not get the group. Changeable on its Field Structures card.
- Bundles Hexa WordPress Plugin Core 3.28.0.

### 13.11.0

- User Profile Fields (2025) and Additional fields are client-friendly: shortcodes and technical notes are developer notes, shown only to administrators. Everyone below administrator sees the short help only (for example "Social media and web URLs." and no shortcode under each link). Change who gets the client view per field group on the ACF structures screen (everyone below administrator, or chosen roles).
- Bundles Hexa WordPress Plugin Core 3.27.0 (client-friendly field view; ImageZoom hover delay, hint and detail panel from 3.26.0).

### 13.10.0

- View As stays on until you end it. A page the viewed user may not open now shows WordPress's refusal with the View As banner, a Back link and the session kept, instead of a bare page that dropped the session on the next click.
- Links carry the View As session from page load, so opening them in a new tab (middle-click, right-click, copied links) stays in the session.
- The toolbar's "View as user" search is available on every page, not only users, editors and single content. Choosing a user opens View As on the page you are on.

### 13.9.1

- An expired or already-used one-click login link now shows "This login link has expired or was already used. Ask for a new one." with a link to the login page, instead of a blank page reading "0". Someone already logged in is taken to the dashboard.

### 13.9.0

- Database Optimization redesigned: summary tiles, Cleanup / Tables / Reports / Settings panels, a cleaner cleanup list with live per-item results, and a slim progress bar with Stop.
- Every table shows the plugin that created it and whether that plugin is active, inactive or not installed, from WP-Optimize's list of 27,000+ known plugin tables (GPLv2+, bundled compressed) plus name matching. Action Scheduler tables are no longer counted as WordPress's own.
- Tables: search, filter chips (Needs work, MyISAM, Space to free, Plugin tables, Inactive or removed plugins), checkboxes with bulk Check / Repair / Convert to InnoDB / Optimize, and one-click Convert all MyISAM, Free all space and Check all.
- Reports: leftover tables grouped by plugin with table count, rows and size; autoloaded settings with size bars.
- The page-load scan counts four items at a time, so the page is ready in about half the time.
- Bundles Hexa WordPress Plugin Core 3.25.0.

### 13.8.1

- Database Optimization: the cleanup and table lists scroll sideways on phones instead of squeezing words letter by letter.

### 13.8.0

- New Database Optimization tab, our own replacement for WP-Optimize and WP Sweep. Live, with no page reloads: scan, clean selected items in batches, and check, repair, convert (MyISAM to InnoDB) and optimize each table one at a time, with a live log and a Stop button.
- Cleans revisions (keeps the newest 5 per post), auto-drafts, old trash, spam and trashed comments, pingbacks, trackbacks, expired transients, embed caches, and leftover post, comment, user and term data and category links, always through WordPress's own delete functions. Optional review-first items: unapproved comments, all transients, duplicate custom fields, unused categories and tags. Retention ages are set on the tab.
- Read-only reports: largest settings loaded on every page, tables not created by WordPress with their likely plugin, and media attached to deleted posts.
- `wp hws db-optimize scan|clean|tables|run` runs the same engine from the command line.
- The Cleanup tab no longer switches WP-Optimize on for a run; it links to the new tab.
- Bundles Hexa WordPress Plugin Core 3.24.1 (shared `TaskRunner` live-progress component).

### 13.7.2

- Font smoothing on every site: text is drawn antialiased on every front-end page (on by default, option `hws_font_smoothing`), matching approved HTML drafts on Mac browsers.

### 13.7.1

- The plugin check lists Simple Local Avatars as the essential avatar plugin instead of WP User Avatars, matching SMP Publication Integration and the author photo code in Hexa WP Core.

### 13.7.0

- New SEO & Rank Math tab with the site's one Rank Math schema switch: On, Off where Hexa plugins print schema (default), or Off on every page. Rank Math stays active for titles, descriptions and sitemaps; only its schema block is removed. Where it is removed, the duplicate image schema of Featured Image From URL is removed too. The SEO / Rank Math report moved from Advanced to this tab.
- Bundles Hexa WordPress Plugin Core 3.22.0, the shared schema library every Hexa plugin now uses.

### 13.6.3

- The auto-update switch code now loads on every request (new `GenericLibrary/generic-auto-updates.php`). In 13.6.2 the switches were activated in every context but their code was still only loaded in wp-admin, so background runs still skipped them.

### 13.6.2

- Auto-Update All Plugins and Auto-Update All Themes now work. They were only switched on during wp-admin page views, so WordPress's background update run never saw them. They now load in every context and cover every plugin, including ones installed later. Plugins on GPL Vault's do-not-update list are skipped.

### 13.6.1

- View As keeps WooCommerce AJAX requests (checkout totals, place order) in the virtual session by appending its token to `wc-ajax` endpoints. Previously checkout opened as the viewed user but its background requests ran without the session.

### 13.6.0

- Bundles Hexa WordPress Plugin Core 3.16.0. New UI Cleanup option "LiteSpeed for Non-Administrators" removes the LiteSpeed post editor box, Media Library columns and admin-bar menu for users who are not administrators, using Core's shared `litespeed_ui()` preset and audience scoping.

### 13.5.0

- Bundles Hexa WordPress Plugin Core 3.15.0. UI Cleanup's Post Editor Comments option now removes the Comments box in PHP (WordPress `remove_meta_box`) instead of hiding it with CSS, and turns on automatically while comments are disabled. New FIFU Post Editor Box option removes the FIFU box. Both come from Core's shared `CleanupPresets`.

### 13.4.6

- Bundles Hexa WordPress Plugin Core 3.14.4, synchronizing the native Elementor Search input's expanded state on reopening and its collapsed state on outside clicks. Preserves inside clicks, unregistered widgets, and the existing natural search and map features.

### 13.4.5

- Bundles Hexa WordPress Plugin Core 3.14.2 with generic natural search time windows for duration-only and keyword-plus-window event searches, while preserving native WordPress and Elementor behavior.

### 13.4.4

- Bundles Hexa WordPress Plugin Core 3.13.4 with nested-search Escape handling and input-height icon alignment for native Elementor Search widgets.

### 13.4.2

- Bundles Hexa WP Plugin Core 3.13.2 with bounded correlated meta constraints for efficient host-owned upcoming-event search eligibility.

### 13.4.1

- Bundles Hexa WP Plugin Core 3.13.1 with corrected live-search status and error-grid presentation.

### 13.4.0

- Bundles Hexa WP Plugin Core 3.13.0, including the generic native Elementor Search adapter for bounded live AJAX search and Loop Item listing grids.

### 13.3.11

- Makes enabled public draft and pending-post links permanent publication-domain URLs, exposes the protected `hws_public_draft_url` REST field to editors, and keeps private or password-protected posts inaccessible.

### 13.3.10
- Moved the generic View As toolbar and account picker into Base Tools with configurable user, editor and single-content locations and optional owner metadata fields. Default disabled.
- Fixed nested destination URL encoding so editor links keep the session action and open correctly in a separate tab.


### 13.3.9

- Exposed the existing administrator-only View As session URL builder for plugin integrations, with an optional same-origin destination so a new isolated tab can open the page being inspected. Administrator authentication cookies remain unchanged.

### 13.3.8

- **Public Draft Links (48 hours)** replaces the 24-hour draft preview and now lives in Base Tools itself (Hexa WP Core 3.10.0 drops its module). A draft or pending post opens for anyone only at its own URL plus the site's secret key, `/?p=ID&draft_key=<key>`, for 48 hours after the post was created. The key is a human-friendly phrase such as `amber-falcon-river-42`, created on first use and stored in the `hws_public_draft_key` option (delete it to rotate). Each draft and pending post gets a **Public link (48h)** action in the Posts list. Without the key, or after 48 hours, the post stays private.

### 13.3.7

- Added **Public Draft Preview (24 hours)** under Features → New / Requested Features, default off. When on, anyone can open a draft dated within the last 24 hours at its own draft URL (`/?p=ID`) without logging in; older drafts return 404. The view is uncached, noindexed, and closed to comments. Bundles Hexa WP Core 3.9.0, which also brings 3.8.0 Calendar/Map link behavior and lightbox and the 3.8.1 lightbox close fix.

### 13.3.6

- The login-mask emergency URLs now require the static key: `/?hws=bypass&hws_key=hexarescue` serves the native login and `/?hws=repair&hws_key=hexarescue` flushes rewrites and purges caches. Requests without the key load normally, and the Masked Login tab shows the full keyed URLs.

### 13.3.5

- Bundled Hexa WP Core 3.7.3, which safely serializes administrator-supplied `wp-config.php` INI and constant values as PHP literals and prevents quote-bearing input from escaping generated assignments.

### 13.3.4

- Fixed a fatal `Class "Hexa\PluginCore\Fields\Field" not found` on sites whose legacy plugins (for example SMP Core Podcast Integration) include the generic library while plugins load: the ACF form-head check now waits for `init`, after Hexa WP Core resolves.

### 13.3.3

- Bundles Hexa WP Core 3.6.1 and adds the signed `external-publishing/users/{id}/profile` route (GET reads, POST writes name, bio, fields and photo through Core's user profile route), so Publish's journalist registry manages author profiles over the HWS Base Tools connection. Role, login and password are never changed.

### 13.3.2

- Bundles Hexa WP Core 3.4.10: without ACF, custom fields now behave exactly as with ACF, including groups built in the ACF admin screen, ACF's location filters, `include_fields` registration and load-safe hooks (verified value-for-value against ACF on hexaprwire.com, herforward.com and jpnmiami.com).

### 13.3.1

- Bundles Hexa WP Core 3.4.4: without ACF, field reads resolve exactly as ACF resolves them and option field references use ACF's `_options_<name>` storage name.

### 13.3.0

- ACF Pro is no longer required. Every custom field, options page, form and ACF lifecycle hook goes through Hexa WP Core 3.4.2 `Fields`: with ACF active nothing changes; without ACF, Base Tools' fields are stored, formatted and edited natively in ACF's storage layout.
- Bundles Hexa WP Core 3.4.2.

### 13.2.22

- Bundles Hexa WP Core 3.2.1: `[hexa_directory]` live search and pagination now work behind web firewalls that block the `dir` URL parameter.

### 13.2.21

- Bundles Hexa WP Core 3.2.0 and enables its shared public components on every HWS site: `[hexa_calendar]` (lightweight month-grid calendar, `docs/calendar.md` in Core), `[hexa_directory]` (live directory search), and the shared `QueryFilter` structure (taxonomy, custom field/ACF, date range, and callback filters). Site plugins or snippets register profiles; sites without profiles are unaffected.

### 13.2.20

- Returns the capability-gated WordPress login alongside each author ID, display name, nicename, email and role so bridge publications preserve the same author identity selected through WP Toolkit.

### 13.2.19

- Adds a dedicated HMAC-authenticated author-directory route so security layers that protect core WordPress users paths cannot intercept campaign author resolution before the bridge callback.

### 13.2.18

- Makes the signed External Publishing bridge resolve its bounded author directory directly after capability-gated HMAC authentication, avoiding nested WordPress user-route rejection by security layers.

### 13.2.17

- Expands the default-off External Publishing API into a complete article-delivery bridge with an allowlisted WordPress REST proxy, body-bound HMAC media uploads, owned article metadata, cache purge and article-audio routes, replay-safe mutations, and native Application Password access to the same bounded plugin capabilities.

### 13.2.16

- Adds a default-off administrator-only View As User feature with isolated request-bound sessions, unchanged administrator authentication, user-list and profile actions, a persistent red identity banner, and immediate session revocation.

### 13.2.15

- Makes `[founder id="gallery"]` the documented alias for the canonical HWS user-profile Photos gallery while retaining `[founder id="photos"]` and `[hws_profile_photos]` for compatibility.

### 13.2.14

- Replaces WordPress Application Password authentication on the default-off External Publishing bridge with a dedicated, encrypted, rotatable HMAC credential bound to timestamped, nonce-protected, body-hashed requests.

### 13.2.13

- Adds the collision-free `[hws_profile_photos]` shortcode for the canonical HWS user-profile Photos gallery.

### 13.2.12

- Adds the `[founder id="photos"]` shortcode for rendering the canonical HWS user-profile Photos gallery, with grid, URL, and attachment-ID output modes.

### 13.2.11

- Adds a default-off External Publishing dashboard control and Application Password-authenticated API for idempotent post creation, readback, updates, and deletion.

### 13.2.10

- Adds the `hws_request_parameter` Elementor Pro display condition with parameter, comparator, and value controls for native URL-driven element visibility.

### 13.2.9

- Moves Require Featured Image enforcement and its existing settings into the HWS Features panel, covering editor controls, REST publication, and server-side publication attempts.
- Adds the HexaPR Wire query IDs and HWS Trimmed ACF Text dynamic tag needed to replace JetEngine listing grids and the JetEngine trim callback with native Elementor Loop Grid documents.

### 13.2.8

- Preserves an existing WordPress Site Icon or readable root `favicon.ico` during Quick Start, returning `action=preserved` without mutation, and generates the HWS fallback only when neither asset exists.
- Bundles Hexa WordPress Plugin Core 3.0.6 with native updater activation-scope preservation, cache invalidation, canonical-folder normalization, and explicit restoration verification.

### 13.2.7

- Renames the shared ACF group to Assets, keeps the existing Brand gallery key and field name stable, and adds the Banners gallery.
- Updates the shared Hexa WP Core registry display and adds automated ACF structure coverage.

### 13.2.6

- Adds a canonical `quotes` repeater with quote text, source URL, and attribution/tagline fields to Testimonial and User - Additional ACF groups.
- Migrates Testimonial `notable_quotes` rows non-destructively, keeps legacy metadata available, and makes the testimonial quote shortcode prefer canonical rows with a legacy fallback.

### 13.2.5

- Reverses the automatic article-image policy introduced in 13.2.0: HWS Base Tools no longer generates fixed-ratio featured-image crops, backfills existing media, rewrites front-end image sources or dimensions, or overrides Rank Math schema, social, robots, and sitemap image output.
- Restores full control of featured-image presentation and SEO image selection to WordPress, the active theme or builder, and the configured SEO provider.

### 13.2.4

- Uses the attachment's descriptive alt text on the crawlable hero and verifies Google News sitemaps only when the saved module and active Rank Math Pro runtime both make that endpoint applicable.
- Adds Default Page Content styling with six exact visual designs, No Style, and code views for the active default renderer.
- Adds Full Site Maintenance Mode with five exact HTML/CSS templates, an administrator bypass, 503/Retry-After/noindex responses, REST/XML-RPC protection, and persisted permalink, cache, and verification steps.

### 13.2.3

- Rewrites a theme-authored raw featured image in the initial singular article HTML so it uses the same 1200px landscape family as metadata and carries crawlable `src`, `srcset`, `sizes`, dimensions, descriptive alt text, eager loading, and high fetch priority.

### 13.2.2

- Generates exact 1200px article crops from landscape sources whose shorter edge needs controlled upscaling, rejects undersized derivative metadata instead of marking an incomplete image family as complete, and reruns backfill with targeted article and sitemap cache refreshes.

### 13.2.1

- Adds the `[hws_testimonial_quote]` shortcode for rendering numbered notable quotes from the current or specified Testimonial, with ACF and raw-meta fallback support.

### 13.2.0

- Adds automatic 1200px 16:9, 4:3, and 1:1 crops for new and existing published article featured images across every installation.
- Extends Rank Math's existing Article graph, Open Graph, Twitter, robots, and image-sitemap output without creating a competing schema provider or overriding a deliberately selected social image.
- Keeps native featured images out of LiteSpeed lazy replacement and adds high fetch priority while preserving responsive WordPress markup.
- Completes targeted Rank Math sitemap invalidation in persistent Redis/object cache, then primes and verifies the affected sitemap endpoints with bounded retries.

### 13.1.1

- Adds reusable notable quote entries to the Testimonial ACF fields as a textarea repeater.

### 13.1.0

- Transfers Organization CPT and field ownership to SFPF Person Profile Integration while retaining the immutable post-type key for compatibility and preventing duplicate registration.

### 13.0.4

- Completes required-plugin provisioning before enabling automatic updates, verifies both WordPress memory constants at `4096M`, and captures `WP_MAX_MEMORY_LIMIT` in rollback snapshots.

### 13.0.3

- Separates LiteSpeed Redis configuration from next-request verification, fails closed for foreign object-cache drop-ins, and accepts an explicit UTC offset of zero during Quick Start identity checks. Synchronized the bundled Hexa WP Core to 3.0.1.

### 13.0.2

- Makes the HWS discussion policy authoritative over importers and other content writers: closed comment or ping defaults are enforced on every post insert/update at final priority and on frontend availability checks, while explicitly enabled discussion remains untouched.

### 13.0.1

- Invalidates stale WordPress plugin discovery before activating a fresh bootstrap install and after rollback, preventing `no_plugin_header` errors when `get_plugins()` was populated earlier in the request. The MU bootstrap loader is now version 2.0.1.

### 13.0.0

- Coordinated major release for the expanded HWS operations, provisioning, review, security, and Quick Start infrastructure, synchronized with Hexa WordPress Plugin Core 3.0.0.

### 12.1.8

- Added an entire-site reading-progress toggle that disables narrower targeting while active, plus independent front-page and dynamically discovered public post-type choices for every single item in selected types.

### 12.1.7

- Kept full Quick Start runs available when later child tasks need input, ensuring the first task can automatically install and activate missing required plugins before dependent actions continue.
- Removed the launch-email prefill workaround; email-dependent tasks validate only themselves and no longer block plugin provisioning or other runnable setup tasks.

### 12.1.6

- Prefilled Quick Start's required Wordfence and SMTP email fields from their configured values or the current administrator so Quick Run is not disabled by blank launch-contact inputs.

### 12.1.5

- Updated the bundled Hexa WP Core package to 2.1.3 so Quick Start distinguishes a selected template from a completed load and gives the Load Template button visible loading, success, and failure feedback.

### 12.1.4

- Moved the generic reading-progress bar from SMP Publication Integration into the HWS Features architecture, including enablement, scope, five shared frontend/admin designs, and the Hexa WP Core color picker.
- Added a one-time, non-destructive migration of existing SMP enablement, scope, Thin style, and color settings while preventing duplicate renderers during staggered plugin updates.

### 12.1.3

- Made Quick Start load the plugin policy it consumes and install or activate missing required plugins through the shared Hexa WP Core provisioner before plugin-dependent setup actions run.

### 12.1.2

- Preserved the canonical 2025 Threads field key while making it an explicit `Threads URL` field with URL validation, legacy-value migration coverage, and shortcode compatibility.
- Updated the bundled Hexa WP Core package to 2.1.2.

### 12.1.1

- Treat duplicate Post Type Transfer callbacks at unexpected hook priorities as critical drift and quarantine every broad query callback.

### 12.1.0

- Added fail-closed, source-validated query-hook adapters for Post Type Transfer 1.6 and Echo RSS Feed Post Generator 5.5.1.2 without editing vendor plugins.
- Capped validated Elementor Pro enhanced-search main queries at a filterable default of 100 while preserving ordinary, smaller, secondary, suppressed, and background queries.
- Skipped Post Type Transfer meta joins when no visibility rules exist, with a bounded cached presence check and complete metadata invalidation.
- Removed HWS-owned unlimited query defaults and changed complete administrative scans to fixed-size batches.
- Updated the bundled Hexa WP Core package to 1.2.0 and its shared frontend query eligibility contract.

### 12.0.0

- Scope WordPress media and editor dependencies to the HWS tabs that use them.
- Preserve asset-heavy tab behavior with explicit full-page navigation.
- Stop loading Cleanup and log-maintenance controllers on Overview requests.

### 11.2.13

- Added Site Kit by Google to the required and recommended WordPress.org plugin policy with direct AJAX install-and-activate support.

### 11.2.12

- Rebuilt the Photos gallery Details panel through the generic Hexa WP Core ACF gallery module.
- Added immediate Details refresh after native ACF add, remove, and reorder changes, including unsaved selections.
- Added larger previews, separate image-data and URL clipboard actions, and gallery-only deletion that preserves Media Library attachments.
- Updated the bundled Hexa WP Core package to 1.1.9.

### 11.2.11

- Scoped podcast plugin recommendations to Podcast Website installs.

### 11.2.10

- Updated the Core gallery clipboard action to fall back cleanly when a browser exposes but rejects the modern Clipboard API.

### 11.2.9

- Added Podcast Website to the canonical website types and mapped it to the publication entity contract.
- Added JetEngine to the explicit red-flag plugin policy.
- Added a selectable Core-powered Details panel below the HWS Photos gallery with full and generated-size URLs, new-tab links, and dynamic clipboard buttons.
- Updated the bundled Hexa WP Core package to 1.1.8.

### 11.2.8

- Added a dedicated Wikidata URL to the canonical HWS user-profile URL group, including legacy metadata migration and shortcode support.

### 11.2.7

- Removed synchronous GitHub version requests from the dashboard sidebar and kept it on local/cached version data.
- Moved the Git updater panels from the default Overview into Update Center so the initial HWS dashboard request stays local.

### 11.2.6

- Added direct new-tab links from the Brand Assets primary-author image card to the WordPress profile editor and public author archive.
- Restored all lazy-loaded plugin inventory AJAX actions so install, activate, refresh, deactivate, and delete controls reach their registered controllers.

### 11.2.5

- Added a dedicated Mail Authentication tab with an ordered SMTP2GO settings, API-key, and test-delivery workflow.
- Added the same full SMTP2GO authentication test to Quick Start and made legacy SMTP health reporting use its authoritative result.

### 11.2.4

- Suppressed the local Brand Template breadcrumb when the active Elementor header already renders a Rank Math breadcrumb.

### 11.2.3

- Made the Rank Math dependency check admin-safe because Rank Math registers its breadcrumb shortcode only for frontend rendering requests.

### 11.2.2

- Replaced Elementor Pro's Yoast-only breadcrumb widget with Elementor's native Shortcode widget and the Rank Math `[rank_math_breadcrumb]` shortcode.
- Added an import dependency check so Brand Templates cannot claim Rank Math breadcrumb support when the shortcode is unavailable.

### 11.2.1

- Preserved escaped Elementor dynamic-tag JSON in versioned managed-template backups.
- Added strict backup decoding and JSON validation so a corrupt snapshot cannot be applied.

### 11.2.0

- Added the Brand Templates dashboard for Author, Page, Single Post, Category, and Tag defaults.
- Added conflict-aware, reversible native Elementor Theme Builder imports with exact preview contexts and conditions.
- Added plugin-owned Author, Page, Category, and Tag fallbacks plus optional scoped Page and Single Post content styles.
- Added Rank Math breadcrumbs, dynamic archive data, responsive current-query grids, duplicate-breadcrumb protection, and focused regression coverage.

### 11.1.7

- Left new sites unclassified until an administrator deliberately selects a website type, without changing existing saved selections.
- Cleaned up the optional primary-author empty state and removed the blank Smart Search selection strip.
- Updated the bundled Hexa WP Core to 1.1.4.

### 11.1.6

- Added a UI Cleanup option that completely removes WooCommerce customer billing and shipping sections from profile and user-edit screens.
- Added the primary WordPress author profile image as a visible Site Icon and favicon source, using the existing PNG and ICO workflow.

### 11.1.5

- Moved the selected primary author’s complete WordPress/ACF field inventory from Website & Primary Entity to the Custom Post Types tab after Field Structures.
- Updated the bundled Hexa WP Core to 1.1.3.

### 11.1.4

- Displayed primary-author social links as labeled rows with their complete clickable URLs.
- Updated the bundled Hexa WP Core to 1.1.2.

### 11.0.0

- Established HWS as the stable source of truth for website classification and optional primary entities.
- Standardized shared CPT, ACF, entity, schema, AJAX, updater, and admin UI integrations on Hexa WP Core 1.0.0.
- Preserved optional entity configuration and existing content, field, slug, and label settings across the major upgrade.

### 10.18.154

- Made HWS the canonical source for website classification and optional primary entities.
- Consolidated shared custom post types and ACF structures behind Hexa WP Core with editable labels and rewrite slugs.
- Removed duplicate legacy CPT/ACF registration paths while preserving existing option state.
- Updated the bundled Hexa WordPress Plugin Core to 0.19.78.
- Consolidated this README; full historical release details remain in Git history.

## Support

Report issues at <https://github.com/mikeyperes/hws-base-tools/issues>.

## License

Proprietary Hexa Web Systems software unless a source file states otherwise.

### Author photo provider

Bundled Core recognizes Simple User Avatar and requires Simple Local Avatars for author photo writes.

### PDF / print library
- **Does:** Bundles Core 3.60.0 generic HTML print/PDF with physical page sizes in inches.
- **Use:** Consuming plugins call `Hexa\PluginCore\PdfPrint\HtmlDocument`; hosts supply Dompdf and protected output.
- **Code:** `lib/hexa-wordpress-plugin-core/src/PdfPrint/`; [documentation](lib/hexa-wordpress-plugin-core/docs/pdf-print.md).
