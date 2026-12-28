<?php
/** Explain the permanent limits and how to use the AI tab, next to the controls. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

use Hexa\PluginCore\WpAdminComponents\{CodeDisplay, CoreUi};
use HWS\BaseTools\PluginRuntime\PluginMetadata;

/** Short lines first. Details for people who write rules stay folded. */
final class Guide {
    /** Area => what no AI account can do there, whatever its role or block rules say. */
    public const LIMITS = [
        'AI roles' => 'open the AI section, or change an AI role or its block rules',
        'Users' => 'create, edit, promote or delete anyone, or change its own role',
        'Sign-in' => 'create application passwords, or change another person’s two-factor sign-in or passkeys',
        'Plugins and themes' => 'install, update, delete or edit the files of one',
        'Server files' => 'edit files such as .htaccess, or upload file types WordPress blocks',
        'WordPress' => 'update it or change its automatic updates',
        'Protected settings' => 'change registration, the default role, administrator email addresses or what each role may do',
        'Networks' => 'act as a network administrator',
    ];
    /** Rule field => [what it does, what it accepts, a short example in a JSON file]. The line form of the example follows from it. */
    private const FIELDS = [
        'plugins' => ['Closes a plugin and prevents switching it on or off.', 'A plugin folder name.', '["gravityforms"]'],
        'tables' => ['Refuses database queries naming this table.', 'A full table name with this site’s prefix.', '["wp_gf_entry"]'],
        'screens' => ['Closes an admin screen, in the menu and by address.', 'An exact file or page name, or the start of a name followed by *.', '["users.php", "gf_*"]'],
        'menus' => ['Same as screen, for menu pages.', 'The same names as screen.', '["gf_entries"]'],
        'post_types' => ['Hides a whole content type.', 'A type name in lowercase, up to 20 characters.', '["patient"]'],
        'post_ids' => ['Hides a single item and everything under it.', 'The number of the item, above zero.', '[12, 40]'],
        'forms' => ['Hides forms and their entries.', 'gravity, cf7, elementor, wpforms or core, then a colon and the form number, or * for all.', '["gravity:*"]'],
        'user_data' => ['Hides details about people. Any one value also closes profiles, authors and comments.', 'list, emails or personal.', '["emails"]'],
        'options' => ['Blocks reading and changing a setting.', 'A setting name with letters, digits, _ and -.', '["blogdescription"]'],
        'rest' => ['Closes a data address and everything below it.', 'A path starting with /, without /wp-json.', '["/wp/v2/comments"]'],
        'ajax' => ['Blocks a background action.', 'An exact name or a name start ending in *.', '["get-comments", "gf_*"]'],
        'exports' => ['Blocks bulk exports. Hiding any content, form, person or setting blocks them too.', 'blocked or allowed. In a file, true or false.', 'true'],
        'file_editing' => ['States that file editing is blocked. It always is.', 'Only blocked. In a file, only true.', 'true'],
        'deny' => ['Removes an ability. This always wins over an added one.', 'An ability name with letters, digits, _ and -.', '["activate_plugins"]'],
        'grant' => ['Adds an ability to a custom role. Not for AI Administrator.', 'An ability name from the list under “How to write block rules”.', '["manage_options"]'],
    ];

    /** List the limits and the matching plugins on this site. */
    public static function limits(): string {
        $html = '<p>These apply to every AI user, with or without block rules. A rule cannot lift them.</p><ul class="hws-ai-cannot">';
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
            . '<p>While it is off, restricted users cannot sign in, their app keys do not work, and they have no abilities. Roles, block rules, users, keys and the activity record all stay. Switching it on again brings everything back as it was.</p>')
            . self::fold('How to connect an AI assistant in your web browser', self::steps([
                'Open “Create an AI user” and create the user without an app key. You get two parts, shown once: one for you and one for the AI.',
                'Open a separate Chrome profile that you keep for the AI. In your usual profile, the assistant may be using your own administrator sign-in.',
                'Sign in there yourself with the details under “For you”. Never paste the password into a chat.',
                'Select “Copy message” under “For the AI” and paste it to the assistant that works in that browser, for example Claude or ChatGPT.',
                'The assistant first tells you which menus it sees. Check that they fit what this user may do before you give it work.',
            ]) . '<p>The message holds no password. It tells the assistant to stop when it is signed out, sees another account or cannot work in your browser.</p>')
            . self::fold('How to connect an AI assistant with an app key', self::steps([
                'Open “Create an AI user” or “Restrict an existing user” and choose what the user may do. A typical role such as Editor or Author needs no block rules.',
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
            'Select “Create role”, then open the role and read what it can and cannot do.',
            'If the AI must not see or change something, type it under “Block rules” in the open role. “How to write block rules” has an example.',
            'Look through the restricted plugins above. A tool that is not on that list follows the role and its block rules.',
        ]) . '<h4>Later changes</h4><ul class="hws-ai-list"><li>To change the rules, open the role, edit the lines under “Block rules” and save.</li><li>To go back, open “Earlier versions” and restore one.</li>'
            . '<li>To delete a role, first give its users another role or remove their restriction.</li><li>If HWS Base Tools is switched off, AI users keep their accounts but have no abilities until it is on again.</li></ul>')
            . self::fold('How to write block rules', self::rules())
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

    /** Describe every kind of rule: what it does, what it takes and an example line. With files, add the matching JSON field. */
    public static function kinds(bool $files = false): string {
        $html = '<dl class="hws-ai-fields">';
        foreach (self::FIELDS as $field => [$does, $accepts, $example]) {
            // Only an empty policy writes no line, and file editing, which is always blocked.
            $lines = RuleText::write([$field => json_decode($example)]) ?: RuleText::KINDS[$field] . ': blocked';
            $html .= '<dt><code>' . esc_html(RuleText::KINDS[$field]) . '</code></dt><dd>' . esc_html($does) . '<br><span>Accepts: ' . esc_html($accepts) . '</span><br><span>Example: <code>'
                . implode('</code> <code>', array_map('esc_html', explode("\n", $lines))) . '</code></span>'
                . ($files ? '<br><span>In a JSON file: <code>' . esc_html('"' . $field . '": ' . $example) . '</code></span>' : '') . '</dd>';
        }
        return $html . '</dl>';
    }

    /** Say what one kind of rule accepts, for the message about a wrong line. */
    public static function accepts(string $field): string {
        return self::FIELDS[$field][1];
    }

    /** Explain the lines first, then files, the server and the limits of the rules, with the complete example. */
    private static function rules(): string {
        $names = Access::grants();
        return '<p>Open the role under “AI roles” and use the box under “Block rules”.</p>' . self::steps([
                'Write one rule on each line: the kind of rule, a colon and the name. Start a note with #.',
                'Take the names from “Names on this site” under the box. Selecting a name adds the line for you.',
                'Select “Check rules”. It lists what will be blocked, names every wrong line by its number and saves nothing.',
                'Select “Save rules”. The rules apply at once to every AI user with this role.',
            ]) . '<p>The box holds all rules of the role. Removing a line removes that rule. Every save is kept under “Earlier versions”, where you can restore it. A rule for a plugin or table this site does not have is kept with a warning, because it blocks nothing.</p>'
            . '<h4>Kinds of rules</h4>' . self::kinds(true)
            . '<h4>Plugins and tables</h4><p>Use the plugin folder, not its display name. WordPress can identify registered screens, actions, data handlers and content types by their code. Shared permissions, aliases and indirect handlers can be ambiguous. Add exact rules for anything the plugin shares or delegates.</p>'
            . '<p>While the AI is signed in, WordPress refuses reads and writes that mention a listed table, even inside a comment or text value. A core table can make whole screens unusable. Direct database connections, cached results, views that hide the table name, tasks without that account and queries before WordPress identifies the user need separate protection.</p>'
            . '<h4>Rules in a file</h4><p>You can upload the same rules as a file, or paste a JSON file into the box, which turns it into lines. A file replaces every rule the role had.</p><ul class="hws-ai-list"><li>A .txt file holds the same lines as the box.</li><li>A .json file needs "version": 1 and may use the fields above. No comments, backslashes, angle brackets or extra fields.</li>'
            . '<li>Up to 64 KB, with letters, digits, _ and - in the file name.</li><li>Up to 256 rules of one kind, with none repeated.</li><li>If anything is wrong, nothing is saved and each problem is listed.</li></ul>'
            . '<h4>From the server</h4><p>Run <code>wp hws ai report --user=&lt;administrator&gt;</code> on the site. The report lists everything it can find as blocked. Keep only what the AI must lose. Check with <code>wp hws ai apply &lt;role&gt; &lt;file&gt; --dry-run</code>, remove <code>--dry-run</code> to save, then use <code>wp hws ai read &lt;role&gt;</code>. The file is .json, or .txt with lines. Supply the administrator on every command. Applying a file is refused while AI access is off. The ready-made role is <code>hws_ai_administrator</code>.</p>'
            . '<h4>Complete example</h4><p>This example hides patient records, forms and personal details. Choose Administrator as the starting role. Replace the sample content types with your own, and review it with your privacy officer. It is a starting point, not a compliance guarantee.</p>'
            . '<p>Public pages, direct file addresses and plugins that skip WordPress permission checks need their own protection.</p>'
            . self::download(self::example('txt'), 'ai-hipaa.txt', 'Download the example as lines') . self::download(self::example('json'), 'ai-hipaa.json', 'Download the example as a JSON file')
            . self::fold('Show the example to copy', CodeDisplay::render(self::example('txt'), ['language' => 'text', 'title' => 'ai-hipaa.txt', 'max_height' => 0]))
            . self::fold('Abilities a rule can add on this site (' . count($names) . ')', '<p>' . implode(' ', array_map(static fn($name) => '<code>' . esc_html($name) . '</code>', $names)) . '</p>')
            . self::fold('For developers', '<p>These filters can only add restrictions. The README has their arguments and examples.</p><ul class="hws-ai-list"><li><code>hws_base_tools_ai_deny_capability</code></li>'
                . '<li><code>hws_base_tools_ai_hide_post</code></li><li><code>hws_base_tools_ai_deny_request</code></li><li><code>hws_base_tools_ai_restricted_plugins</code></li></ul>');
    }

    /** Read the shipped example, as lines (txt) or as a file (json), so the page and the download never differ. */
    public static function example(string $form): string {
        return (string) file_get_contents(PluginMetadata::root_path() . '/docs/ai-hipaa.' . $form);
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
