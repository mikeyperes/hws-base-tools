<?php
/** Show the documented authoring rules next to the controls that use them. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

use HWS\BaseTools\PluginRuntime\PluginMetadata;

/** Collapsed help keeps the main controls short on small screens. */
final class Guide {
    public const FLOOR = 'AI accounts cannot open the AI section, change AI roles or policies, create, promote, remove or delete users, edit other users, change their own role, use application passwords, edit plugin or theme files, install, update or delete plugins or themes, or act as multisite super administrators. They cannot change registration, the default role, administrator email addresses, role definitions or network administrators. They cannot open, use, activate or deactivate listed plugins that can run code, edit files or replace the database. These limits apply even with no restriction file. Other settings and plugin controls follow the role and its restrictions.';
    private const HELP = [
        'How to create an AI role' => <<<'TEXT'
Choose a unique name (1–80 bytes), a starting role and an optional JSON file. Save, review the effective abilities and restrictions, then create a dedicated account. To change grants or denials, edit a copy of the example and upload the entire replacement. Editing without a file keeps the current rules. Restore copies an earlier policy into a new revision and preserves the current name and starting role. Move all assigned users under Users → All Users before deleting a role. Deleting it removes its history.
Review the installed tools listed under Permanent limits before assigning a role. The list includes inactive plugins. All AI accounts are blocked from their screens, actions, REST routes and dedicated permissions. A file cannot make an exception. Trusted developers can extend the list with hws_base_tools_ai_restricted_plugins. Review unlisted tools separately. Only allow plugin activation when appropriate, since disabling a security plugin can remove its protections.
General Settings can save ordinary changes. WordPress ignores protected fields in that form and rejects direct requests to change them. The permanent write limits protect users_can_register, default_role, admin_email, new_admin_email, role definitions ending in user_roles and multisite registration and site administrators. The file still controls which settings an account can read.
The starting role supplies all its enabled capabilities, including site-specific plugin permissions. Grants add existing site capabilities. For example, add manage_options and edit_theme_options to Editor to allow settings and navigation. To block activation and deactivation, deny activate_plugins. Denials, protected resources and permanent limits win. When HWS Base Tools is inactive, WordPress retains account records and assignment keys but supplies no AI role privileges. Reactivation restores the definitions. Use dedicated accounts with no additional roles, direct privileges or network super administrator access.
TEXT,
        'How to write the restriction file' => <<<'TEXT'
Save one UTF-8 JSON object as a simple name ending in .json (letters, digits, underscores and hyphens). Maximum 65,536 bytes. No duplicate keys, comments, backslashes, escapes, angle brackets, code, nulls, nested objects or extra fields. Only version is required. Missing lists are empty. Lists contain at most 256 unique values, each string at most 160 bytes. An invalid document changes nothing. WordPress keeps validated data and revisions in the database. Files are never evaluated or placed in the media library.
version is the integer 1. grant and deny are arrays of capability names. Use the current grant list on the AI tab. Capability names come from roles registered on this site. A removed capability stops granting access. Unknown grants and mandatory prohibitions are refused. deny, options and ajax use exact names made of ASCII letters, digits, underscores and hyphens. options blocks reads and updates of the named settings. ajax blocks the exact action.
screens and menus accept admin PHP basenames or page slugs (the same characters with an optional .php ending). Both hide links and refuse direct requests. post_types uses lowercase letters, digits, underscores or hyphens, at most 20 characters. post_ids contains positive integer IDs. Children such as revisions inherit protection. rest uses slash-prefixed paths without a trailing slash, query or /wp-json prefix. Each segment uses letters, digits, underscores or hyphens. A path covers its descendants.
forms uses provider:key. Choose gravity, cf7, elementor, wpforms or core. Use an internal form or widget ID (letters, digits, underscores or hyphens) or * for every form. A protected form closes that provider’s shared entry managers, add-ons and exports when they cannot isolate it safely. user_data accepts list, emails and personal. Any one closes shared directories, profiles, author details and comments together. exports is a boolean, default false. Any hidden records also close bulk export. file_editing is always true and cannot be disabled.
Start the example from Administrator. General Settings, Menus and unrelated plugin settings stay available. The example blocks sensitive forms and entries, personal data, exports and the named resources. It also blocks the all-options listing while allowing authorized settings saves. Replace sample patient types and add actual post IDs, private options and site-specific paths. Review every custom data source and public page with your privacy officer before use. This HIPAA example is a starting point, not a compliance guarantee. Public content, direct file URLs, database access and third-party code that bypasses WordPress permission checks need independent controls.
TEXT,
        'How to create an AI user' => <<<'TEXT'
Select a saved AI role, enter a unique username and account email, then generate a password or supply 16–256 bytes without control characters or surrounding spaces. Leave email off unless the recipient and mail system are approved. The optional recipient starts at the site administrator address and can be changed. Email carries the password in plain text and other mail systems may retain it. Copy the password after success before dismissing it or leaving. If delivery fails the account still exists. Use WordPress password reset if needed.
TEXT,
    ];

    /** Use the shipped example as the source of the displayed and downloaded document. */
    public static function html(): string {
        $html = '<p>' . esc_html(self::FLOOR) . '</p><p><strong>HIPAA example only. This is a starting point, not a compliance guarantee.</strong></p>';
        $installed = RestrictedPlugins::installed();
        $html .= '<p><strong>Permanent limits · Restricted plugins installed here</strong></p>';
        $html .= $installed ? '<ul><li>' . implode('</li><li>', array_map('esc_html', $installed)) . '</li></ul>'
            : '<p>No listed plugins are installed.</p>';
        foreach (self::HELP as $title => $help) {
            $html .= '<details class="hpc-inline-details"><summary>' . esc_html($title) . '</summary>';
            foreach (explode("\n", $help) as $paragraph) {
                $html .= '<p>' . esc_html($paragraph) . '</p>';
            }
            if ($title === 'How to write the restriction file') {
                $json = file_get_contents(PluginMetadata::root_path() . '/docs/ai-hipaa.json');
                $html .= '<p>Permitted grants</p><p>' . esc_html(implode(', ', Access::grants())) . '</p>';
                $html .= '<p><a download="ai-hipaa.json" href="data:application/json;charset=utf-8,' . esc_attr(rawurlencode($json)) . '">Download HIPAA example</a></p>';
                $html .= '<pre style="white-space:pre-wrap;overflow-wrap:anywhere">' . esc_html($json) . '</pre>';
                $html .= '<p>Developers can add denials with hws_base_tools_ai_deny_capability, hws_base_tools_ai_hide_post and hws_base_tools_ai_deny_request. See the README for arguments and examples.</p>';
            }
            $html .= '</details>';
        }
        return $html;
    }
}
