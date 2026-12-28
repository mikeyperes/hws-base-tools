<?php
/** Explain the permanent limits and how to use the AI tab, next to the controls. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

use Hexa\PluginCore\WpAdminComponents\{CodeDisplay, CoreUi};
use HWS\BaseTools\PluginRuntime\PluginMetadata;

/** Short lines first. Rules for file authors stay folded. */
final class Guide {
    /** Area => what no AI account can do there, whatever its role or file says. */
    public const LIMITS = [
        'AI roles' => 'open the AI section, or change an AI role or its file',
        'Users' => 'create, edit, promote or delete anyone, or change its own role',
        'Sign-in' => 'create application passwords, or change another person’s two-factor sign-in or passkeys',
        'Plugins and themes' => 'install, update, delete or edit the files of one',
        'Server files' => 'edit files such as .htaccess, or upload file types WordPress blocks',
        'WordPress' => 'update it or change its automatic updates',
        'Protected settings' => 'change registration, the default role, administrator email addresses or what each role may do',
        'Networks' => 'act as a network administrator',
    ];
    /** File field => [what it does, what it accepts, a short example]. */
    private const FIELDS = [
        'version' => ['The file format. The only required field.', 'The number 1.', '1'],
        'grant' => ['Adds abilities to custom roles. Leave empty for AI Administrator.', 'Ability names from the list below.', '["manage_options"]'],
        'deny' => ['Removes abilities. This always wins over grant.', 'Ability names: letters, digits, _ and -.', '["activate_plugins"]'],
        'plugins' => ['Closes a plugin and prevents switching it on or off.', 'Folder names from the site report.', '["gravityforms"]'],
        'tables' => ['Refuses database queries naming these tables.', 'Full table names with this site’s prefix.', '["wp_gf_entry"]'],
        'screens' => ['Closes admin screens, in the menu and by address.', 'Use an exact file or page name, or end a name start with *.', '["users.php", "gf_*"]'],
        'menus' => ['Same as screens, for menu pages.', 'The same names as screens.', '["gf_entries"]'],
        'post_types' => ['Hides whole content types.', 'Type names in lowercase, up to 20 characters.', '["patient"]'],
        'post_ids' => ['Hides single items and everything under them.', 'Numbers above zero.', '[12, 40]'],
        'forms' => ['Hides forms and their entries.', 'gravity, cf7, elementor, wpforms or core, then a colon and the form number, or * for all.', '["gravity:*"]'],
        'user_data' => ['Hides details about people. Any one value also closes profiles, authors and comments.', 'list, emails or personal.', '["emails"]'],
        'options' => ['Blocks reading and changing named settings.', 'Setting names: letters, digits, _ and -.', '["blogdescription"]'],
        'rest' => ['Closes data addresses and everything below them.', 'A path starting with /, without /wp-json.', '["/wp/v2/comments"]'],
        'ajax' => ['Blocks background actions.', 'An exact name or a name start ending in *.', '["get-comments", "gf_*"]'],
        'exports' => ['Blocks bulk exports. Hiding any content, form, person or setting blocks them too.', 'true or false.', 'true'],
        'file_editing' => ['States that file editing is blocked. It always is.', 'Only true.', 'true'],
    ];

    /** List the limits and the matching plugins on this site. */
    public static function limits(): string {
        $html = '<p>These apply to every AI user, with or without a restriction file. A file cannot lift them.</p><ul class="hws-ai-cannot">';
        foreach (self::LIMITS as $area => $words) {
            $html .= '<li><strong>' . esc_html($area) . '</strong> ' . esc_html($words) . '</li>';
        }
        $html .= '</ul><p>An AI user can still set up two-factor sign-in for itself.</p><h4>Restricted plugins on this site</h4>';
        $installed = RestrictedPlugins::installed();
        return $html . ($installed ? '<p>These can run code, change files or replace the database. AI users cannot open them or switch them on or off.</p><ul class="hws-ai-list"><li>'
            . implode('</li><li>', array_map('esc_html', $installed)) . '</li></ul>' : '<p>None of the restricted plugins is installed here.</p>');
    }

    /** Fold the three guides separately, so only the wanted one takes space. */
    public static function instructions(): string {
        return self::fold('How to switch AI access on and off', '<p>The toggle at the top saves as soon as you use it. The first time you switch it on, it makes a ready AI Administrator role. It creates no user and no app key.</p>'
            . '<p>While it is off, restricted users cannot sign in, their app keys do not work, and they have no abilities. Roles, files, users, keys and the activity record all stay. Switching it on again brings everything back as it was.</p>')
            . self::fold('How to connect an AI assistant in your web browser', self::steps([
                'Open “Create an AI user” and create the user without an app key. You get two parts, shown once: one for you and one for the AI.',
                'Open a separate Chrome profile that you keep for the AI. In your usual profile, the assistant may be using your own administrator sign-in.',
                'Sign in there yourself with the details under “For you”. Never paste the password into a chat.',
                'Select “Copy message” under “For the AI” and paste it to the assistant that works in that browser, for example Claude or ChatGPT.',
                'The assistant first tells you which menus it sees. Check that they fit what this user may do before you give it work.',
            ]) . '<p>The message holds no password. It tells the assistant to stop when it is signed out, sees another account or cannot work in your browser.</p>')
            . self::fold('How to connect an AI assistant with an app key', self::steps([
                'Open “Create an AI user” or “Restrict an existing user” and choose what the user may do. A typical role such as Editor or Author needs no file.',
                'Open the user under “Restricted users” and select “Create app key”. A new AI user can get its first key when you create it.',
                'Select “Copy message” and paste it to your AI assistant, for example Claude or ChatGPT. It says how to connect and what is not allowed.',
                'Ask the assistant to run the first check in the message and tell you the result.',
                'Delete the key under “Restricted users” when the work is done, or when someone else may have seen it.',
            ]) . '<p>The assistant must be able to send signed-in web requests. Many plain chat windows cannot, and the message asks the assistant to say so.</p>'
                . '<p>An app key is a WordPress application password. The site keeps only a scrambled copy, so a lost key cannot be shown again. Create a new one instead.</p>')
            . self::fold('How to restrict an existing user', self::steps([
                'Open “Restrict an existing user” and type the username or email address.',
                'Choose what the user may do, then select “Restrict this user”. The limits apply at once, also where the user is already signed in.',
                'To give the earlier role back, open the user under “Restricted users” and choose “Remove the restriction”.',
            ]) . '<p>The earlier role is kept on record. Removing the restriction deletes the user’s app keys from this section and signs it out everywhere. You cannot restrict yourself or the last administrator.</p><p>App passwords the user had before do not work while it is restricted.</p>')
            . self::fold('How to create an AI role', self::steps([
            'You only need this for your own limits. Choosing a typical role for a user makes the matching AI role by itself.',
            'Open “Create an AI role” and enter a name.',
            'Choose the starting role. The AI begins with everything that role can do on this site, including abilities added by plugins.',
            'Add a restriction file if the AI must not see or change something. Start from the example.',
            'Select “Create role”, then open the role and read what it can and cannot do.',
            'Look through the restricted plugins above. A tool that is not on that list follows the role and its file.',
        ]) . '<h4>Later changes</h4><ul class="hws-ai-list"><li>To change the rules, upload a complete new file. It replaces the old one.</li><li>To go back, open “Earlier versions” and restore one.</li>'
            . '<li>To delete a role, first give its users another role or remove their restriction.</li><li>If HWS Base Tools is switched off, AI users keep their accounts but have no abilities until it is on again.</li></ul>')
            . self::fold('How to write the restriction file', self::file())
            . self::fold('How to create an AI user', self::steps([
                'Open “Create an AI user”, choose what it may do, and enter a username and an email address no other account uses.',
                'Select “Generate password”, or type your own. The list under the field shows what it still needs.',
                'Switch on “Email the sign-in details” only if that address and your mail system may hold a password in plain text.',
                'Leave the app key switched on if an AI assistant will connect without a web browser.',
                'Select “Create AI user”. With an app key you get one message for the assistant. Without one you get the sign-in details for you and a message without the password for the assistant. Both are shown once.',
            ]) . '<p>If the email fails, the account still exists. Copy the password from the screen, or reset it later under Users.</p><p>Use a separate account for each AI, with no other role.</p>');
    }

    /** Number the steps in the order they are done. */
    private static function steps(array $steps): string {
        return '<ol class="hpc-steps"><li>' . implode('</li><li>', array_map('esc_html', $steps)) . '</li></ol>';
    }

    /** Describe the file field by field, then give the complete example and the names it may use. */
    private static function file(): string {
        $html = '<p>The file is plain text in JSON form, saved with a simple name such as my-rules.json. Only version is required. A replacement removes any earlier file rules you leave out. Permanent limits always remain.</p><h4>Fields</h4><dl class="hws-ai-fields">';
        foreach (self::FIELDS as $name => [$does, $accepts, $example]) {
            $html .= '<dt><code>' . esc_html($name) . '</code></dt><dd>' . esc_html($does) . '<br><span>Accepts: ' . esc_html($accepts) . '</span><br><span>Example: <code>' . esc_html($example) . '</code></span></dd>';
        }
        $html .= '</dl><h4>File rules</h4><ul class="hws-ai-list"><li>Up to 64 KB, with letters, digits, _ and - in the file name.</li><li>Up to 256 values in a list, with no value repeated.</li>'
            . '<li>No comments, backslashes, angle brackets or extra fields.</li><li>If anything is wrong, nothing is saved and each problem is listed.</li></ul>'
            . '<h4>Plugins and tables</h4><p>Use the plugin folder, not its display name. WordPress can identify registered screens, actions, data handlers and content types by their code. Shared permissions, aliases and indirect handlers can be ambiguous. Add exact denials for anything the plugin shares or delegates.</p>'
            . '<p>While the AI is signed in, WordPress refuses reads and writes that mention a listed table, even inside a comment or text value. A core table can make whole screens unusable. Direct database connections, cached results, views that hide the table name, tasks without that account and queries before WordPress identifies the user need separate protection.</p>'
            . '<h4>From the server</h4><p>Run <code>wp hws ai report --user=&lt;administrator&gt;</code> on the site. The report lists everything it can find as blocked. Keep only what the AI must lose. Check with <code>wp hws ai apply &lt;role&gt; &lt;file&gt; --dry-run</code>, remove <code>--dry-run</code> to save, then use <code>wp hws ai read &lt;role&gt;</code>. Supply the administrator on every command. Applying a file is refused while AI access is off. The ready-made role is <code>hws_ai_administrator</code>.</p>'
            . '<h4>Complete example</h4><p>This example hides patient records, forms and personal details. Choose Administrator as the starting role. Replace the sample content types with your own, and review it with your privacy officer. It is a starting point, not a compliance guarantee.</p>'
            . '<p>Public pages, direct file addresses and plugins that skip WordPress permission checks need their own protection.</p>'
            . self::download(self::example(), 'ai-hipaa.json', 'Download the example file')
            . self::fold('Show the example to copy', CodeDisplay::render(self::example(), ['language' => 'json', 'title' => 'ai-hipaa.json', 'max_height' => 0]));
        $names = Access::grants();
        return $html . self::fold('Abilities a file can add on this site (' . count($names) . ')', '<p>' . implode(' ', array_map(static fn($name) => '<code>' . esc_html($name) . '</code>', $names)) . '</p>')
            . self::fold('For developers', '<p>These filters can only add restrictions. The README has their arguments and examples.</p><ul class="hws-ai-list"><li><code>hws_base_tools_ai_deny_capability</code></li>'
                . '<li><code>hws_base_tools_ai_hide_post</code></li><li><code>hws_base_tools_ai_deny_request</code></li><li><code>hws_base_tools_ai_restricted_plugins</code></li></ul>');
    }

    /** Read the shipped example, so the page and the download never differ. */
    public static function example(): string {
        return (string) file_get_contents(PluginMetadata::root_path() . '/docs/ai-hipaa.json');
    }

    /** Offer a document as a download without storing it anywhere. */
    public static function download(string $json, string $file, string $label): string {
        return '<p><a class="hpc-button secondary" download="' . esc_attr($file) . '" href="data:application/json;charset=utf-8,' . esc_attr(rawurlencode($json)) . '">' . esc_html($label) . '</a></p>';
    }

    /** Reuse Core's fold. The page address does not need to remember these. */
    private static function fold(string $title, string $body): string {
        return CoreUi::collapsible(['title' => $title, 'body_html' => $body, 'query_state' => false, 'class' => 'hws-ai-fold']);
    }
}
