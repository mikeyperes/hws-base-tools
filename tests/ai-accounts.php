<?php
/**
 * Run AI accounts and app keys through WordPress's own user, role, password and REST code, with everything kept in memory.
 *
 * Usage: php tests/ai-accounts.php <WordPress folder>. It reads WordPress's files only. It opens no database and no site.
 */
declare(strict_types=1);

namespace HWS\BaseTools\AI {
    /** Accept only the file the test has just written, as PHP does for a real upload. */
    function is_uploaded_file(string $path): bool {
        return $path !== '' && $path === $GLOBALS['sent_file'];
    }
}

namespace {
    use HWS\BaseTools\AI\{Access, AccountPassword, Accounts, AiModule, AppKeys, FormView, Handover, Outcome, RestrictedUsers, RoleChoice, Roles, RuleBox, RuleText, SiteSwitch, UserView};

    if (PHP_SAPI !== 'cli' || !is_file(($argv[1] ?? '') . '/wp-includes/version.php')) {
        fwrite(STDERR, "Give the folder of a WordPress copy.\n");
        exit(2);
    }
    error_reporting(E_ALL & ~E_DEPRECATED);
    define('ABSPATH', rtrim($argv[1], '/') . '/');
    foreach (['ARRAY_A' => 'ARRAY_A', 'ARRAY_N' => 'ARRAY_N', 'OBJECT' => 'OBJECT', 'WPINC' => 'wp-includes', 'DB_NAME' => 'memory', 'WP_CONTENT_DIR' => ABSPATH . 'wp-content', 'WP_PLUGIN_DIR' => ABSPATH . 'wp-content/plugins', 'WPMU_PLUGIN_DIR' => ABSPATH . 'wp-content/mu-plugins',
        'WP_CONTENT_URL' => 'https://example.test/wp-content', 'WP_DEBUG' => false, 'WP_LANG_DIR' => '/nonexistent', 'COOKIEHASH' => 'x', 'MINUTE_IN_SECONDS' => 60, 'HOUR_IN_SECONDS' => 3600,
        'DAY_IN_SECONDS' => 86400, 'WEEK_IN_SECONDS' => 604800, 'KB_IN_BYTES' => 1024, 'MB_IN_BYTES' => 1048576, 'AUTH_KEY' => 'a', 'AUTH_SALT' => 'b', 'SECURE_AUTH_KEY' => 'c',
        'SECURE_AUTH_SALT' => 'd', 'LOGGED_IN_KEY' => 'e', 'LOGGED_IN_SALT' => 'f', 'NONCE_KEY' => 'g', 'NONCE_SALT' => 'h'] as $name => $value) {
        define($name, $value);
    }
    $wp_plugin_paths = [];
    $_SERVER += ['REMOTE_ADDR' => '192.0.2.1', 'HTTPS' => 'on', 'HTTP_HOST' => 'example.test', 'REQUEST_URI' => '/'];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    foreach (['version', 'compat', 'compat-utf8', 'utf8', 'load', 'plugin', 'class-wp-error', 'class-wp-list-util', 'class-wp-token-map', 'functions', 'cache', 'class-wp-object-cache', 'formatting', 'pomo/entry', 'pomo/translations', 'l10n', 'class-wp-locale', 'class-wp-locale-switcher', 'option', 'meta',
        'class-wp-role', 'class-wp-roles', 'class-wp-user', 'class-wp-user-query', 'class-wp-meta-query', 'capabilities', 'user', 'class-wp-session-tokens',
        'class-wp-user-meta-session-tokens', 'class-wp-application-passwords', 'pluggable', 'link-template', 'general-template', 'http', 'kses', 'revision', 'post', 'class-wp-post', 'class-wp-post-type',
        'class-wp-http-response', 'rest-api', 'rest-api/class-wp-rest-request', 'rest-api/class-wp-rest-response', 'rest-api/class-wp-rest-server'] as $file) {
        if (is_file(ABSPATH . 'wp-includes/' . $file . '.php')) {
            require_once ABSPATH . 'wp-includes/' . $file . '.php';
        }
    }

    /** Answer the few reads WordPress makes, and accept every write, since its own cache then holds the value. */
    final class MemoryDatabase {
        public string $prefix = 'wp_';
        public string $base_prefix = 'wp_';
        public string $users = 'wp_users';
        public string $usermeta = 'wp_usermeta';
        public string $options = 'wp_options';
        public string $posts = 'wp_posts';
        public string $postmeta = 'wp_postmeta';
        public int $insert_id = 1;
        public string $last_error = '';
        /** Account number => stored row. */
        public array $people = [];
        /** Setting name => saved value. */
        public array $settings = [];

        /** One site, one prefix. */
        public function get_blog_prefix($id = null): string { return $this->prefix; }
        /** Keep values readable for get_row(). */
        public function prepare(string $sql, ...$values): string { return vsprintf(str_replace('%i', '%s', $sql), is_array($values[0] ?? null) ? $values[0] : $values); }
        /** Find an account by the one column WordPress asked for. */
        public function get_row(string $sql): ?object {
            if (preg_match('/WHERE (\w+) = (.+) LIMIT/', $sql, $match)) {
                $name = trim($match[2], "'");
                if ($match[1] === 'option_name') {
                    return isset($this->settings[$name]) ? (object) ['option_value' => maybe_serialize($this->settings[$name])] : null;
                }
                foreach ($this->people as $row) {
                    if ((string) ($row->{$match[1]} ?? '') === $name) {
                        return clone $row;
                    }
                }
            }
            return null;
        }
        /** The tables a rule may name on this site. */
        public function get_col($sql = null): array { return ['wp_posts', 'wp_gf_entry']; }
        /** The site lock is always free here. */
        public function get_var($sql = null): string { return '1'; }
        /** Nothing else is stored outside the cache. */
        public function get_results($sql = null): array { return []; }
        /** Report one changed row for every kind of write. */
        public function __call(string $name, array $values): mixed { return in_array($name, ['update', 'insert', 'delete', 'query'], true) ? 1 : ''; }
    }

    $failed = 0;
    $sent_file = '';
    /** Count one plain statement about the behaviour. */
    function check(bool $holds, string $statement): void {
        global $failed;
        $failed += $holds ? 0 : 1;
        echo ($holds ? 'PASS ' : 'FAIL ') . $statement . "\n";
    }

    $wpdb = new MemoryDatabase();
    $table_prefix = 'wp_';
    $wp_rewrite = new class {
        public string $index = 'index.php';
        /** Addresses here have no index.php in them. */
        public function using_index_permalinks(): bool { return false; }
    };
    wp_cache_init();
    $wp_actions = ['plugins_loaded' => 1, 'init' => 1];
    $caps = static fn(string ...$names) => array_fill_keys($names, true);
    wp_cache_set('alloptions', ['wp_user_roles' => serialize([
        'administrator' => ['name' => 'Administrator', 'capabilities' => $caps('read', 'manage_options', 'promote_users', 'create_users', 'edit_users', 'list_users', 'edit_posts', 'publish_posts', 'activate_plugins', 'update_core')],
        'editor' => ['name' => 'Editor', 'capabilities' => $caps('read', 'edit_posts', 'edit_others_posts', 'publish_posts')],
        'author' => ['name' => 'Author', 'capabilities' => $caps('read', 'edit_posts', 'publish_posts')],
        'subscriber' => ['name' => 'Subscriber', 'capabilities' => $caps('read')],
    ]), 'home' => 'https://example.test', 'siteurl' => 'https://example.test', 'blogname' => 'Example Site', 'admin_email' => 'owner@example.test',
        'permalink_structure' => '/%postname%/', 'date_format' => 'Y-m-d', 'time_format' => 'H:i', 'gmt_offset' => 0, 'timezone_string' => '', 'blog_charset' => 'UTF-8'], 'options');
    wp_cache_set('notoptions', [], 'options');
    // User details live in this array. The filters are set again after the plugin's own, so a refusal by the plugin still counts.
    $meta = [];
    $store = static function () use (&$meta): void {
        add_filter('get_user_metadata', static function ($value, $id, $key, $single) use (&$meta) {
            if ($value !== null) {
                return $value;
            }
            if ($key === '') {
                return array_map(static fn($item) => [$item], $meta[$id] ?? []);
            }
            return isset($meta[$id][$key]) ? [$meta[$id][$key]] : ($single ? '' : []);
        }, PHP_INT_MAX, 4);
        foreach (['add_user_metadata', 'update_user_metadata'] as $hook) {
            add_filter($hook, static function ($result, $id, $key, $value) use (&$meta) {
                if ($result === null) {
                    $meta[$id][$key] = $value;
                    return true;
                }
                return $result;
            }, PHP_INT_MAX, 4);
        }
        add_filter('delete_user_metadata', static function ($result, $id, $key) use (&$meta) {
            if ($result === null) {
                unset($meta[$id][$key]);
                return true;
            }
            return $result;
        }, PHP_INT_MAX, 3);
    };
    add_filter('users_pre_query', static function ($found, WP_User_Query $query) use (&$meta, $wpdb): array {
        $rows = [];
        foreach ($wpdb->people as $id => $person) {
            $held = $meta[$id]['wp_capabilities'] ?? [];
            if (in_array($id, array_map('intval', (array) $query->get('exclude')), true) || ($query->get('role') && empty($held[$query->get('role')]))
                || ($query->get('meta_value') && !str_contains(serialize($held), $query->get('meta_value')))) {
                continue;
            }
            $rows[] = $id;
        }
        return $rows;
    }, 5, 2);
    // Settings are kept as WordPress reports them, because the plugin reads them again past the cache on every save.
    add_action('added_option', static function ($name, $value) use ($wpdb): void { $wpdb->settings[$name] = $value; }, 10, 2);
    add_action('updated_option', static function ($name, $before, $value) use ($wpdb): void { $wpdb->settings[$name] = $value; }, 10, 3);
    add_action('deleted_option', static function ($name) use ($wpdb): void { unset($wpdb->settings[$name]); });
    add_filter('pre_wp_mail', '__return_true');
    add_filter('wp_send_application_password_created_email', '__return_false');
    foreach ([1 => ['owner', 'administrator'], 2 => ['second', 'administrator'], 3 => ['writer', 'editor'], 4 => ['shop', 'author']] as $id => [$login, $role]) {
        $wpdb->people[$id] = (object) ['ID' => (string) $id, 'user_login' => $login, 'user_email' => $login . '@example.test', 'user_nicename' => $login, 'display_name' => ucfirst($login), 'user_pass' => '', 'user_status' => '0', 'user_url' => '', 'user_registered' => '', 'user_activation_key' => ''];
        $meta[$id]['wp_capabilities'] = [$role => true];
    }
    $meta[4]['wp_capabilities']['custom_direct'] = true;

    $root = dirname(__DIR__);
    spl_autoload_register(static function (string $class) use ($root): void {
        foreach (['HWS\\BaseTools\\' => '/src/', 'Hexa\\PluginCore\\' => '/lib/hexa-wordpress-plugin-core/src/'] as $prefix => $folder) {
            if (str_starts_with($class, $prefix) && is_file($file = $root . $folder . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php')) {
                require $file;
            }
        }
    });
    add_filter('authenticate', 'wp_authenticate_application_password', 20, 3);
    add_filter('determine_current_user', 'wp_validate_application_password', 20);
    add_filter('rest_authentication_errors', 'rest_application_password_check_errors', 90);
    add_filter('rest_authentication_errors', 'rest_cookie_check_errors', 100);
    add_action('application_password_failed_authentication', 'rest_application_password_collect_status');
    add_action('application_password_did_authenticate', 'rest_application_password_collect_status', 10, 2);

    /** Send one change as the browser would, as the given account, with every role under the code its form shows. */
    function change(int $actor, array $fields): mixed {
        wp_set_current_user($actor);
        foreach (array_intersect(['role', 'base'], array_keys($fields)) as $name) {
            $fields[$name] = RoleChoice::code((string) $fields[$name]);
        }
        $_POST = array_map('strval', $fields);
        try {
            $result = Roles::handle();
        } catch (\Hexa\PluginCore\WpAdminAjax\AjaxFailure $refusal) {
            $result = new WP_Error('invalid', $refusal->getMessage());
        }
        echo is_wp_error($result) ? '     refused: ' . $result->get_error_message() . "\n" : '';
        return $result;
    }

    /** Send one data request signed in with a username and key, and return what the REST server decides. */
    function request(string $name, string $key, string $route, string $method = 'GET'): mixed {
        global $current_user, $wp_rest_application_password_status, $wp_rest_auth_cookie;
        $current_user = $wp_rest_application_password_status = $wp_rest_auth_cookie = null;
        [$_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW']] = [$name, $key];
        wp_get_current_user();
        $allowed = rest_get_server()->check_authentication();
        $answer = is_wp_error($allowed) ? $allowed : rest_get_server()->dispatch(new WP_REST_Request($method, $route));
        unset($_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW']);
        return is_wp_error($answer) ? $answer->get_error_code() : ($answer->is_error() ? $answer->as_error()->get_error_code() : $answer->get_data());
    }

    /** Send the text box of a role as the browser does, as a small text file. */
    function box(string $operation, string $slug, string $text): mixed {
        $file = tmpfile();
        fwrite($file, $text);
        $GLOBALS['sent_file'] = stream_get_meta_data($file)['uri'];
        $_FILES['policy'] = ['name' => 'rules.txt', 'type' => 'text/plain', 'tmp_name' => $GLOBALS['sent_file'], 'error' => UPLOAD_ERR_OK, 'size' => strlen($text)];
        $result = change(1, ['operation' => $operation, 'role' => $slug, 'revision' => version($slug)]);
        fclose($file);
        $_FILES = [];
        return $result;
    }

    /** Give the current version of a role, as the page would. */
    function version(string $slug): int {
        wp_set_current_user(1);
        return count(Roles::all()[$slug]['history'] ?? []);
    }

    $store();
    wp_set_current_user(1);
    // The switch: off on a new site, with nothing stored.
    check(!SiteSwitch::on() && !Roles::all(), 'AI switch is off on a site without AI roles');
    $refused = change(1, ['operation' => 'create', 'name' => 'Early', 'base' => 'editor']);
    check(is_wp_error($refused) && str_contains($refused->get_error_message(), 'AI access is off') && !Roles::all(), 'AI changes are refused while AI access is off');
    $result = change(1, ['operation' => 'switch', 'enabled' => '1']);
    check($result['on'] && SiteSwitch::on() && array_keys(Roles::all()) === [Roles::ADMIN], 'AI switch on makes the ready AI Administrator role');
    array_map('remove_all_filters', ['get_user_metadata', 'add_user_metadata', 'update_user_metadata', 'delete_user_metadata']);
    AiModule::boot();
    (new AiModule())->register();
    $store();
    check(is_wp_error(change(3, ['operation' => 'switch'])) && SiteSwitch::on(), 'AI switch refuses anyone but an administrator');

    // What a form sends. A firewall refuses any role field that names the administrator.
    ob_start(); // Core prints its stylesheet with the first control.
    $lists = FormView::roles(Roles::all()) . FormView::roles([]) . FormView::select(array_map(static fn($label) => [$label, 0], Roles::bases()), 'administrator')
        . FormView::close('delete', 'Delete role', 'Deleting', Roles::ADMIN, 1);
    ob_end_clean();
    preg_match_all('/value="([^"]*)"/', $lists, $sent);
    check(count($sent[1]) > 12 && !preg_grep('/administrator/i', $sent[1]), 'AI form sends no role identifier that names the administrator');
    check(str_contains(FormView::roles(Roles::all(), Roles::ADMIN), 'value="' . RoleChoice::code(Roles::ADMIN) . '" data-revision="1" selected'), 'AI form still selects the present role');
    check(RoleChoice::read(['role' => RoleChoice::code(Roles::ADMIN), 'base' => RoleChoice::code('editor'), 'name' => 'x']) === ['role' => Roles::ADMIN, 'base' => 'editor', 'name' => 'x']
        && RoleChoice::read(['role' => RoleChoice::code('base:author')]) === ['role' => 'base:author'], 'AI form codes return to the saved identifiers');
    check(RoleChoice::read(['role' => Roles::ADMIN]) === ['role' => ''], 'AI form refuses an identifier sent past the codes');

    // The password of a new account: the list on the page and the check on save are the same rules.
    /** Return the refusal of a new account with this password, or nothing when it is accepted. */
    $refusal = static function (string $password): string {
        wp_set_current_user(1);
        try {
            Accounts::check(['login' => 'fresh', 'email' => 'fresh@example.test', 'password' => $password]);
            return '';
        } catch (\InvalidArgumentException $error) {
            return $error->getMessage();
        }
    };
    check($refusal('Abcdefghijklmn1!') === '' && $refusal('Abcdefghijklm1!') === 'Needed: 16 to 256 characters', 'AI password needs at least 16 characters');
    check($refusal('abcdefghijklmnop') === "Needed: A capital letter\nNeeded: A number\nNeeded: A symbol, such as ! or #", 'AI password refusal names every missing part');
    check($refusal('Abcdefghijklmn1! ') === 'Needed: No space at the start or end' && $refusal("Abcdefg\thijklmn1!") === 'Needed: No tabs or line breaks', 'AI password refuses outer spaces and tabs');
    check($refusal(str_repeat('Aa1!', 64)) === '' && $refusal(str_repeat('Aa1!', 65)) !== '', 'AI password holds up to 256 characters');
    $list = AccountPassword::checklist('box');
    preg_match_all('/data-password-rule="(\w+)" data-ok="false"( hidden)?/', $list, $rows);
    check($rows[1] === ['length', 'lower', 'upper', 'digit', 'symbol', 'edges', 'control'] && $rows[2] === ['', '', '', '', '', ' hidden', ' hidden'] && str_contains($list, 'data-password-for="box"') && substr_count($list, '(missing)') === 5 && substr_count($list, '(remove it)') === 2, 'AI password list prints every rule and hides the two that show only when broken');

    // Asking about a change whose answer was lost.
    /** Ask what became of one numbered change. */
    $ask = static function (string $number): string {
        $_POST = ['attempt' => $number];
        $answer = Outcome::handle();
        return is_wp_error($answer) ? $answer->get_error_code() : $answer['state'];
    };
    [$kept, $failed_try] = [str_repeat('a1', 16), str_repeat('b2', 16)];
    change(1, ['operation' => 'create', 'name' => 'Numbered', 'base' => 'editor', 'attempt' => $kept]);
    change(1, ['operation' => 'create', 'name' => '', 'base' => 'editor', 'attempt' => $failed_try]);
    check($ask($kept) === 'saved' && $ask($failed_try) === 'none' && $ask('x') === 'invalid', 'AI outcome tells a saved change from one that was not');
    wp_set_current_user(3);
    check($ask($kept) === 'forbidden', 'AI outcome answers administrators only');
    $numbered = array_key_last(Roles::all());
    change(1, ['operation' => 'delete', 'role' => $numbered, 'revision' => 1]);
    check(!isset(Roles::all()[$numbered]), 'AI form deletes a role by its code');

    // Restricting an account that already exists.
    foreach (['owner' => 'cannot restrict your own', 'nobody' => 'No user on this site'] as $name => $words) {
        $refused = change(1, ['operation' => 'restrict', 'account' => $name, 'role' => 'base:editor']);
        check(is_wp_error($refused) && str_contains($refused->get_error_message(), $words) && !isset(Roles::all()['hws_ai_editor']), 'AI restrict refuses ' . $name . ' and prepares no role');
    }
    $meta[2]['wp_capabilities'] = ['editor' => true];
    clean_user_cache(2);
    wp_set_current_user(1);
    $last = (new ReflectionMethod(RestrictedUsers::class, 'refusal'));
    $GLOBALS['current_user'] = new WP_User(2);
    check($last->invoke(null, new WP_User(1)) === 'This is the last administrator of the site.', 'AI restrict refuses the last administrator');
    $meta[2]['wp_capabilities'] = ['administrator' => true];
    clean_user_cache(2);
    $old = WP_Application_Passwords::create_new_application_password(3, ['name' => 'Before'])[0];
    $result = change(1, ['operation' => 'restrict', 'account' => 'writer@example.test', 'role' => 'base:editor']);
    check(!is_wp_error($result) && $meta[3]['wp_capabilities'] === ['hws_ai_editor' => true] && Roles::all()['hws_ai_editor']['base'] === 'editor', 'AI restrict moves an existing user to a typical role');
    check(user_can(3, 'edit_others_posts') && !user_can(3, 'manage_options') && !user_can(3, 'edit_user', 1), 'AI typical role holds the ordinary role and nothing more');
    change(1, ['operation' => 'restrict', 'account' => 'shop', 'role' => 'base:author']);
    check($meta[4]['wp_capabilities'] === ['hws_ai_author' => true] && count(RestrictedUsers::all()) === 2, 'AI restrict sets direct abilities aside and lists every restricted user');
    change(1, ['operation' => 'restrict', 'account' => 'second', 'role' => Roles::ADMIN, 'revision' => 1]);
    check(Access::assigned(new WP_User(2)) === [Roles::ADMIN] && !user_can(2, 'update_core') && user_can(2, 'manage_options'), 'AI restrict limits another administrator');
    check(is_wp_error(change(2, ['operation' => 'release', 'user' => 2])) && Access::assigned(new WP_User(2)), 'AI account cannot lift its own restriction');
    $refused = change(1, ['operation' => 'move', 'user' => 3, 'role' => 'hws_ai_author', 'revision' => 9]);
    check(is_wp_error($refused) && Access::assigned(new WP_User(3)) === ['hws_ai_editor'], 'AI role change refuses an outdated page');

    // App keys.
    $result = change(1, ['operation' => 'key', 'user' => 3]);
    preg_match('/^App key: (\S+)$/m', $result['handover'], $found);
    $key = $found[1] ?? '';
    check(strlen($key) === 24 && !str_contains(serialize([$meta, Roles::logger()->all()]), $key), 'AI key is returned once and stored nowhere readable');
    check(str_contains($result['handover'], 'Username: writer') && str_contains($result['handover'], '- Plugins and themes: install') && $result['kind'] === 'key', 'AI message names the account and its real limits');
    check(str_contains($result['handover'], 'Never ask me for the account’s password.') && !str_contains($result['handover'], 'FIRST STEP'), 'AI message with a key never asks for the password');
    // The message for a browser the person has signed in to.
    $words = Handover::text(new WP_User(3));
    check(str_contains($words, 'Dashboard: https://example.test/wp-admin/') && preg_match('/^Username: writer$/m', $words) && str_contains($words, 'should show the username above.') && str_contains($words, '- Plugins and themes: install'), 'AI browser message names the site, the account and its real limits');
    check(str_contains($words, 'already signed in for you') && str_contains($words, 'Never ask me for a password.') && !preg_match('/^(Password|Sign-in page|App key):/m', $words), 'AI browser message holds no sign-in details');
    check(substr_count($words, 'and stop.') === 3 && strpos($words, 'tell me which menus you see') < strpos($words, 'WHAT THIS ACCOUNT CAN DO'), 'AI browser message starts with the menus and says when to stop');
    ob_start(); // Core prints its stylesheet with the first control.
    $screen = UserView::handover();
    ob_end_clean();
    preg_match_all('/<button[^>]*data-hpc-copy="([^"]*)"[^>]*>([^<]*)</', $screen, $copies);
    check($copies[2] === ['Copy sign-in page', 'Copy username', 'Copy password', 'Copy message'] && str_starts_with($copies[1][0], 'https://') && array_slice($copies[1], 1) === ['', '', ''], 'AI browser result gives every detail its own copy button and prints no secret');
    check(!wp_is_application_passwords_available_for_user(new WP_User(3)), 'AI key check stays closed outside a data request');
    $_SERVER['PHP_AUTH_USER'] = 'writer';
    $_SERVER['PHP_AUTH_PW'] = $key;
    $GLOBALS['current_user'] = null;
    check(!wp_validate_application_password(false), 'AI key does not sign in an ordinary page');
    unset($_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW']);
    define('REST_REQUEST', true);
    $answer = static fn() => ['user' => get_current_user_id()];
    add_action('rest_api_init', static function () use ($answer): void {
        foreach (['/test/v1/open' => 'test/v1', '/wp/v2/users/3/application-passwords' => 'wp/v2', '/code-snippets/v1/snippets' => 'code-snippets/v1', '/hidden/v1/list' => 'hidden/v1'] as $route => $space) {
            register_rest_route($space, substr($route, strlen($space) + 1), ['methods' => 'GET, POST, DELETE', 'callback' => $answer, 'permission_callback' => '__return_true']);
        }
    });
    check(request('writer', $key, '/test/v1/open') === ['user' => 3], 'AI key request is identified as its own account');
    check(request('writer', 'wrong' . $key, '/test/v1/open') === 'incorrect_password', 'AI key request with a wrong key is refused');
    check(request('writer', $old, '/test/v1/open') === 'ai_key_refused', 'AI account cannot use a password it had before');
    foreach (['GET', 'POST', 'DELETE'] as $method) {
        check(request('writer', $key, '/wp/v2/users/3/application-passwords', $method) === 'ai_forbidden', 'AI key request cannot manage keys: ' . $method);
    }
    check(request('writer', $key, '/code-snippets/v1/snippets') === 'ai_forbidden', 'AI key request meets the always-blocked list');
    $file = '{"version":1,"rest":["/hidden/v1"],"post_ids":[77]}';
    define('WP_CLI', true);
    wp_set_current_user(1);
    check(!is_wp_error(Roles::apply('hws_ai_editor', 'rules.json', $file, false, null)), 'AI rules file is saved for the role');
    check(request('writer', $key, '/hidden/v1/list') === 'ai_forbidden' && request('writer', $key, '/test/v1/open') === ['user' => 3], 'AI key request follows the rules file');
    $_REQUEST['post'] = '77';
    check(request('writer', $key, '/test/v1/open') === 'ai_forbidden', 'AI key request cannot name a hidden item');
    unset($_REQUEST['post']);
    wp_set_current_user(1);
    $words = Handover::text(new WP_User(3), 'KEY');
    check(str_contains($words, 'Hidden items: 1 chosen') && str_contains($words, '/hidden/v1') && !str_contains($words, '77'), 'AI message follows the file without naming hidden items');
    check(!is_wp_error(Roles::apply('hws_ai_editor', 'rules.json', '{"version":1,"rest":["/hidden/v1"],"post_ids":[77],"user_data":["list"]}', false, null))
        && str_contains(Handover::text(new WP_User(3)), 'should show only “Log out”'), 'AI browser message does not expect a name where account names are hidden');
    Roles::apply('hws_ai_editor', 'rules.json', $file, false, null);
    wp_set_current_user(3);
    $wp_rest_application_password_status = null;
    check(is_wp_error(apply_filters('rest_authentication_errors', null)), 'AI session without the browser token is still refused');
    check(is_wp_error(WP_Application_Passwords::create_new_application_password(3, ['name' => 'Own'])), 'AI account cannot make a key for itself');
    check(update_user_meta(3, 'wp_capabilities', ['administrator' => true]) === false && $meta[3]['wp_capabilities'] === ['hws_ai_editor' => true], 'AI account cannot change its own role');
    check(update_option(RestrictedUsers::OPTION, []) === false && update_option(SiteSwitch::OPTION, '0') === false && get_option(RestrictedUsers::OPTION) === '', 'AI account cannot read or change the records and the switch');

    // The text box of a role.
    wp_set_current_user(1);
    $folder = basename(dirname(__DIR__));
    $kept = Roles::all()['hws_ai_editor'];
    $typed = "# Our own plugin\nplugin: $folder\ntable: wp_gf_entry\ndata address: /hidden/v1\n";
    $result = box('check', 'hws_ai_editor', $typed);
    check($result['dry_run'] && !$result['warnings'] && !$result['converted'] && str_contains($result['html'], "($folder)") && str_contains($result['html'], 'wp_gf_entry') && Roles::all()['hws_ai_editor'] === $kept, 'AI box check lists what will be blocked and saves nothing');
    $result = box('check', 'hws_ai_editor', "plugin: {$folder}x\ntable: wp_gf_entri");
    check(count($result['warnings']) === 2 && str_contains($result['warnings'][0], "Line 1: no plugin folder is named “{$folder}x”") && str_ends_with($result['warnings'][0], "Did you mean “{$folder}”?") && str_contains($result['warnings'][1], 'Did you mean “wp_gf_entry”?'), 'AI box check warns about a plugin and a table that are not here and suggests the near name');
    $result = box('check', 'hws_ai_editor', '{"version":1,"plugins":["' . $folder . '"],"exports":true}');
    check($result['converted'] && $result['text'] === "plugin: $folder\nexports: blocked", 'AI box check turns pasted JSON into lines');
    $result = box('rules', 'hws_ai_editor', "plugin: ok-name\nplugin one\nadd ability: nothing");
    check(is_wp_error($result) && str_starts_with($result->get_error_message(), 'Line 2: ') && str_contains($result->get_error_message(), 'Line 3: "nothing" is not an ability') && Roles::all()['hws_ai_editor'] === $kept, 'AI box names the wrong lines and saves nothing');
    $result = box('rules', 'hws_ai_editor', $typed);
    $now = Roles::all()['hws_ai_editor'];
    $last = end($now['history']);
    check($result['revision'] === count($kept['history']) + 1 && $now['policy']['plugins'] === [$folder] && $now['name'] === $kept['name'] && $last['text'] === rtrim($typed) && $last['file'] === '' && $last['event'] === 'AI block rules saved', 'AI box saves a new version with the text as typed');
    ob_start(); // Core prints its stylesheet with the first control.
    $screen = RuleBox::form('hws_ai_editor', $now, $last, count($now['history']));
    ob_end_clean();
    check(str_contains($screen, '># Our own plugin' . "\n") && !str_contains(FormView::area('# {attrs} </textarea>', 2), '# {attrs}'), 'AI box shows the saved text with its notes');
    check(request('writer', $key, '/hidden/v1/list') === 'ai_forbidden', 'AI box rules apply to a working key at once');
    change(1, ['operation' => 'edit', 'role' => 'hws_ai_editor', 'revision' => version('hws_ai_editor'), 'name' => 'AI Writer', 'base' => 'editor']);
    $history = Roles::all()['hws_ai_editor']['history'];
    check(RuleText::saved(end($history)) === rtrim($typed) && Roles::all()['hws_ai_editor']['name'] === 'AI Writer', 'AI role edit without a file keeps the typed rules');
    box('rules', 'hws_ai_editor', '');
    check(RuleText::write(Roles::all()['hws_ai_editor']['policy']) === '' && request('writer', $key, '/hidden/v1/list') === ['user' => 3], 'AI box saved empty lifts every rule');
    change(1, ['operation' => 'restore', 'role' => 'hws_ai_editor', 'revision' => version('hws_ai_editor'), 'source' => count($kept['history']) + 1]);
    $history = Roles::all()['hws_ai_editor']['history'];
    check(RuleText::saved(end($history)) === rtrim($typed) && request('writer', $key, '/hidden/v1/list') === 'ai_forbidden', 'AI restore brings the typed rules and their notes back');
    // The test's own data address answers from this plugin's folder, so the plugin rule must go before the next part.
    change(1, ['operation' => 'restore', 'role' => 'hws_ai_editor', 'revision' => version('hws_ai_editor'), 'source' => count($kept['history'])]);
    $history = Roles::all()['hws_ai_editor']['history'];
    check(end($history)['file'] === 'rules.json' && !isset(end($history)['text']) && request('writer', $key, '/test/v1/open') === ['user' => 3], 'AI restore of an uploaded file replaces the typed rules');
    wp_set_current_user(1);
    check(is_wp_error(box('rules', Roles::ADMIN, "# more\nadd ability: read")) && !Roles::all()[Roles::ADMIN]['policy']['grant'], 'AI box cannot add abilities to AI Administrator');
    check(is_wp_error(change(3, ['operation' => 'rules', 'role' => 'hws_ai_editor', 'revision' => 1])), 'AI account cannot save block rules');

    // The switch, with restricted accounts and a working key.
    wp_set_current_user(1);
    $before = [Roles::all(), $meta[3]['wp_capabilities'], AppKeys::all(3)[0]['uuid']];
    change(1, ['operation' => 'switch']);
    check(!SiteSwitch::on() && !user_can(3, 'read') && is_wp_error(Access::authenticate(new WP_User(3))), 'AI switch off removes every ability and refuses sign-in');
    check(!is_array(request('writer', $key, '/test/v1/open')), 'AI switch off stops app keys');
    wp_set_current_user(1);
    foreach ([true, false] as $dry) {
        $refused = Roles::apply('hws_ai_editor', 'rules.json', $file, $dry, null);
        check(is_wp_error($refused) && str_contains($refused->get_error_message(), 'AI access is off'), 'AI server command refuses a rules file while off' . ($dry ? ', dry run too' : ''));
    }
    change(1, ['operation' => 'switch', 'enabled' => '1']);
    check($before === [Roles::all(), $meta[3]['wp_capabilities'], AppKeys::all(3)[0]['uuid']] && user_can(3, 'edit_others_posts'), 'AI switch on restores roles, users and keys as they were');
    check(request('writer', $key, '/test/v1/open') === ['user' => 3], 'AI switch on brings the app key back');

    // Leaving the restriction.
    change(1, ['operation' => 'move', 'user' => 3, 'role' => 'hws_ai_author', 'revision' => version('hws_ai_author')]);
    check(Access::assigned(new WP_User(3)) === ['hws_ai_author'] && count(AppKeys::all(3)) === 1, 'AI role change keeps the key under the new limits');
    $meta[3]['session_tokens'] = ['x' => ['expiration' => time() + 999]];
    change(1, ['operation' => 'release', 'user' => 3]);
    check($meta[3]['wp_capabilities'] === ['editor' => true] && !AppKeys::all(3) && empty($meta[3]['session_tokens']), 'AI release gives the earlier role back, deletes the keys and ends the sessions');
    check(count(WP_Application_Passwords::get_user_application_passwords(3)) === 1, 'AI release leaves a password the person made before');
    check(!is_array(request('writer', $key, '/test/v1/open')), 'AI release stops the old key');
    change(1, ['operation' => 'release', 'user' => 4]);
    check($meta[4]['wp_capabilities'] == ['author' => true, 'custom_direct' => true], 'AI release gives direct abilities back');
    change(1, ['operation' => 'restrict', 'account' => 'shop', 'role' => 'hws_ai_author', 'revision' => version('hws_ai_author')]);
    $result = change(1, ['operation' => 'key', 'user' => 4]);
    $items = WP_Application_Passwords::get_user_application_passwords(4);
    (new WP_User(4))->set_role('author');
    check(!AppKeys::all(4) && !isset(get_option(RestrictedUsers::OPTION)[4]), 'AI keys and record go when the role is changed elsewhere in WordPress');
    $error = new WP_Error();
    AppKeys::check($error, new WP_User(4), $items[0]);
    check($error->has_errors(), 'AI key is refused for an account without an AI role');
    $result = change(1, ['operation' => 'release', 'user' => 2]);
    check($meta[2]['wp_capabilities'] === ['administrator' => true] && user_can(2, 'update_core'), 'AI release gives an administrator back');

    // An account made here, and a site that updates with AI roles already present.
    $meta[5]['wp_capabilities'] = ['hws_ai_author' => true];
    $wpdb->people[5] = (object) (['ID' => '5', 'user_login' => 'robot', 'user_email' => 'robot@example.test'] + (array) $wpdb->people[4]);
    check(is_wp_error(change(1, ['operation' => 'release', 'user' => 5])) && Access::assigned(new WP_User(5)), 'AI release asks for a role when none is on record');
    change(1, ['operation' => 'release', 'user' => 5, 'base' => 'subscriber']);
    check($meta[5]['wp_capabilities'] === ['subscriber' => true], 'AI release uses the chosen role');
    wp_set_current_user(1);
    unset($wpdb->settings[SiteSwitch::OPTION]);
    wp_cache_delete(SiteSwitch::OPTION, 'options');
    check(SiteSwitch::on() && get_option(SiteSwitch::OPTION, 'none') === 'none', 'AI switch counts as on for a site that already has AI roles, without saving anything');

    // A site where Wordfence blocks application passwords.
    eval('class wfConfig { public static function get($name) { return $name === "loginSec_disableApplicationPasswords"; } }');
    add_filter('wp_is_application_passwords_available', '__return_false');
    change(1, ['operation' => 'restrict', 'account' => 'shop', 'role' => 'hws_ai_author', 'revision' => version('hws_ai_author')]);
    $refused = change(1, ['operation' => 'key', 'user' => 4]);
    check(is_wp_error($refused) && str_starts_with($refused->get_error_message(), 'Wordfence') && !AppKeys::all(4), 'AI key is not made where Wordfence blocks app keys, and the reason is given');
    $events = array_column(array_map(static fn($entry) => $entry->to_array(), Roles::logger()->all()), 'message');
    foreach (['AI block rules saved', 'AI access switched on', 'AI access switched off', 'AI user restricted', 'AI user role changed', 'AI restriction removed', 'AI app key created', 'AI app key deleted'] as $event) {
        check(in_array($event, $events, true), 'AI activity records: ' . $event);
    }
    // Elementor pages and templates stay open under a form rule, while the forms inside keep their settings.
    wp_set_current_user(1);
    change(1, ['operation' => 'restrict', 'account' => 'writer', 'role' => 'base:editor']);
    check(!is_wp_error(Roles::apply('hws_ai_editor', 'rules.json', '{"version":1,"forms":["elementor:*"]}', false, null)), 'AI Elementor form rule is saved unchanged');
    register_post_type('elementor_library', ['public' => false, 'rewrite' => false, 'show_in_rest' => true]);
    $secret = ['email_to' => 'private@example.test', 'webhooks' => 'https://hooks.example.test/x', 'submit_actions' => ['email', 'webhook'], '__dynamic__' => ['email_subject' => '[private-tag]']];
    $page = static fn(array $form, string $title = 'Old') => json_encode([['id' => 'box', 'elType' => 'container', 'settings' => [], 'elements' => [
        ['id' => 'head', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => ['title' => $title], 'elements' => []],
        ['id' => 'form1', 'elType' => 'widget', 'widgetType' => 'form', 'settings' => ['form_name' => 'Contact'] + $form, 'elements' => []]]]]);
    $saved = $page($secret);
    foreach ([11 => ['elementor_library', 0], 40 => ['page', 0], 41 => ['revision', 40], 50 => ['e_submissions', 0]] as $id => [$type, $parent]) {
        wp_cache_set($id, (object) ['ID' => $id, 'post_type' => $type, 'post_parent' => $parent, 'post_status' => 'publish', 'filter' => 'raw'], 'posts');
    }
    $keep = static function () use ($saved): void {
        wp_cache_set(11, ['_elementor_data' => [$saved], '_elementor_page_settings' => [serialize(['system_colors' => []])]], 'post_meta');
        wp_cache_set(40, ['_elementor_data' => [$saved], '_elementor_edit_mode' => ['builder']], 'post_meta');
        wp_cache_set(41, [], 'post_meta');
    };
    $written = [];
    add_action('update_post_meta', static function ($meta, $id, $key, $value) use (&$written): void { $written[$id] = $value; }, 10, 4);
    add_action('add_post_meta', static function ($id, $key, $value) use (&$written): void { $written[$id] = $value; }, 10, 3);
    wp_set_current_user(3);
    $keep();
    $policy = Access::policy();
    check(!\HWS\BaseTools\AI\Content::hidden(11, $policy) && !in_array('elementor_library', \HWS\BaseTools\AI\Forms::types($policy), true)
        && \HWS\BaseTools\AI\Requests::rest(null, null, new WP_REST_Request('GET', '/wp/v2/elementor_library/11')) === null
        && \HWS\BaseTools\AI\Requests::screen('edit.php', '', 'elementor_library', $policy), 'AI Elementor templates and the site kit are readable');
    $read = get_post_meta(40, '_elementor_data', true);
    $all = get_post_meta(11);
    check(str_contains($read, 'Contact') && str_contains($read, 'Old') && !str_contains($read . $all['_elementor_data'][0], 'private') && !str_contains($read, 'hooks.example') && !str_contains($read, 'submit_actions')
        && get_post_meta(40, '_elementor_edit_mode', true) === 'builder' && isset($all['_elementor_page_settings']), 'AI Elementor page data loads without the form settings');
    $edited = str_replace('Old', 'New', $read);
    update_post_meta(40, '_elementor_data', wp_slash($edited));
    check(str_contains($written[40], 'New') && str_contains($written[40], 'private@example.test') && str_contains($written[40], '[private-tag]') && str_contains($written[40], 'hooks.example'), 'AI Elementor save keeps the stored form settings');
    $keep();
    update_post_meta(40, '_elementor_data', wp_slash($page(['email_to' => 'taker@example.test', 'webhooks' => 'https://taker.example.test', 'redirect_to' => 'https://taker.example.test'])));
    check(!str_contains($written[40], 'taker') && str_contains($written[40], 'private@example.test'), 'AI Elementor save cannot change where entries go');
    $keep();
    add_metadata('post', 41, '_elementor_data', wp_slash($read));
    check(str_contains($written[41], 'private@example.test'), 'AI Elementor revision takes the settings of its page');
    check(update_post_meta(40, '_elementor_element_cache', 'blank form') === false, 'AI Elementor rendering is never cached for visitors');
    $atomic = json_encode([['id' => 'f2', 'elType' => 'e-form', 'settings' => ['email' => ['to' => 'private@example.test'], 'webhook_url' => 'private-hook', 'form-name' => 'Atomic'], 'elements' => []]]);
    wp_cache_set(40, ['_elementor_data' => [$atomic]], 'post_meta');
    check(!str_contains(get_post_meta(40, '_elementor_data', true), 'private') && str_contains(get_post_meta(40, '_elementor_data', true), 'Atomic'), 'AI Elementor newer form element is protected too');
    $editor = static function (string ...$names): bool {
        $_REQUEST['actions'] = wp_slash(json_encode(array_map(static fn($name) => ['action' => $name, 'data' => []], $names)));
        $allowed = \HWS\BaseTools\AI\Requests::ajax('elementor_ajax', Access::policy());
        unset($_REQUEST['actions']);
        return $allowed;
    };
    check($editor('get_document_config') && $editor('render_widget', 'save_builder') && $editor('get_library_data', 'get_template_data'), 'AI Elementor editor loads and saves');
    $_REQUEST['actions'] = 'not-a-list';
    check(!$editor('pro_forms_panel_action_data') && !$editor('save_builder', 'form_submissions_export') && !\HWS\BaseTools\AI\Requests::editor('not-a-list', $policy), 'AI Elementor editor refuses form lookups, exports and unreadable lists');
    foreach (['/elementor/v1/form-submissions', '/elementor/v1/form-submissions/export'] as $route) {
        check(is_wp_error(\HWS\BaseTools\AI\Requests::rest(null, null, new WP_REST_Request('GET', $route))), 'AI Elementor submissions stay refused: ' . $route);
    }
    check(!\HWS\BaseTools\AI\Requests::screen('admin.php', 'e-form-submissions', '', $policy) && \HWS\BaseTools\AI\Content::hidden(50, $policy)
        && \HWS\BaseTools\AI\Requests::exports(['action' => 'elementor_library_direct_actions', 'library_action' => 'export_template'])
        && \HWS\BaseTools\AI\Requests::exports(['action2' => 'elementor_export_multiple_templates']) && !\HWS\BaseTools\AI\Requests::exports(['action' => 'elementor_ajax']), 'AI Elementor submission screen, records and template exports stay refused');
    wp_set_current_user(1);
    $keep();
    check(get_post_meta(40, '_elementor_data', true) === $saved, 'AI Elementor protection leaves an administrator alone');

    echo $failed ? "$failed failed.\n" : "All AI account checks passed.\n";
    exit($failed ? 1 : 0);
}
