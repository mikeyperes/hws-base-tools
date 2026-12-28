<?php
/** Show one AI role as a compact row that opens into its details, history and forms. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

use Hexa\PluginCore\WpAdminComponents\{CodeDisplay, CoreUi};

/** Everything a first-time administrator needs comes first. Exact names and rare actions stay folded. */
final class RoleView {
    /** Render the row. The address key lets the screen reopen the role that was just saved. */
    public static function row(string $slug, array $role, int $users): string {
        $number = count($role['history']);
        $current = $role['history'][$number - 1];
        $base = Roles::bases()[$role['base']] ?? '';
        $facts = [
            $base !== '' ? 'Starts from ' . $base : 'Starting role is missing, so access is blocked',
            sprintf(_n('%d user', '%d users', $users, 'hws-base-tools'), $users),
            self::source($current),
        ];
        $meta = '<span class="hws-ai-facts">' . implode('', array_map(static fn($fact) => '<span>' . esc_html($fact) . '</span>', $facts)) . '</span>';
        return CoreUi::collapsible([
            'title' => $role['name'], 'meta_html' => $meta, 'class' => 'hws-ai-role', 'query_key' => self::key($slug),
            'body_html' => self::body($slug, $role, $current, $number, $users),
        ]);
    }

    /** Name the row in the page address without depending on the role's display name. */
    public static function key(string $slug): string {
        return 'ai-role-' . str_replace('_', '-', $slug);
    }

    /** Stack the plain summary, the block rules and the folded actions. */
    private static function body(string $slug, array $role, array $current, int $number, int $users): string {
        $held = Access::effective($role);
        $summary = Abilities::summary($held, Access::grants());
        $html = '';
        if (!$held) {
            $html .= '<p class="hpc-callout">This role has no abilities at the moment. Edit the role and choose a starting role that exists on this site.</p>';
        }
        $can = self::areas($summary['can']);
        if ($summary['other']) {
            $can .= '<li><strong>Other plugins</strong> ' . esc_html(sprintf(_n('%d more ability', '%d more abilities', $summary['other'], 'hws-base-tools'), $summary['other'])) . ', named under “Exact names for developers”</li>';
        }
        $html .= '<h4>What it can do</h4>' . ($can ? '<ul class="hws-ai-can">' . $can . '</ul>' : '<p>Nothing.</p>');
        $html .= '<h4>What it cannot do</h4><ul class="hws-ai-cannot">' . self::areas($summary['cannot'])
            . '<li><strong>Permanent limits</strong> <a href="#hws-ai-limits">see what no AI role can ever do</a></li></ul>';
        $html .= '<h4>Block rules</h4>' . self::file($current) . RuleBox::form($slug, $role, $current, $number);
        $html .= self::fold('Exact names for developers', self::exact($held, $current['policy']));
        $html .= self::fold('Edit this role or upload a rules file', self::editor($slug, $role));
        $html .= self::fold('Earlier versions (' . ($number - 1) . ')', self::history($slug, $role, $number));
        return $html . self::fold('Delete this role', self::remove($slug, $role, $number, $users));
    }

    /** One line per area of the site. */
    private static function areas(array $areas): string {
        $html = '';
        foreach ($areas as $area => $words) {
            $html .= '<li><strong>' . esc_html($area) . '</strong> ' . esc_html($words) . '</li>';
        }
        return $html;
    }

    /** Name where the rules of one version came from, in a few words. */
    public static function source(array $revision): string {
        if ($revision['uploaded'] && $revision['file'] !== '') {
            return 'Block rules from ' . $revision['file'];
        }
        return RuleText::write($revision['policy']) === '' ? 'No block rules' : 'Block rules typed on this page';
    }

    /** Say who saved the rules, when, and what they take away. */
    public static function file(array $revision): string {
        $nothing = '<p>It can do what its starting role can do, except the permanent limits.</p>';
        if (!$revision['uploaded']) {
            return '<p>No block rules yet.</p>' . $nothing;
        }
        return '<p><strong>' . esc_html(self::source($revision)) . '</strong><br>Saved by ' . esc_html($revision['uploader']) . '<br>' . self::time((int) $revision['uploaded']) . '</p>'
            . (self::rules($revision['policy']) ?: $nothing);
    }

    /** List what a set of rules takes away in plain words, or return nothing when it takes nothing away. The check before saving shows the same list. */
    public static function rules(array $policy): string {
        $rows = Abilities::rules($policy);
        foreach (['deny' => 'Abilities it loses', 'grant' => 'Abilities added to it'] as $key => $label) {
            if (!empty($policy[$key])) {
                $rows[] = [$label, $policy[$key], true];
            }
        }
        if (!$rows) {
            return '';
        }
        $html = '<ul class="hws-ai-rules">';
        foreach ($rows as [$label, $values, $code]) {
            $html .= '<li><strong>' . esc_html($label) . '</strong> '
                . ($code ? implode(' ', array_map(static fn($value) => '<code>' . esc_html($value) . '</code>', $values)) : esc_html(implode(', ', $values))) . '</li>';
        }
        return $html . '</ul>';
    }

    /** Keep raw ability names and the stored rules available without putting them in the way. */
    private static function exact(array $held, array $policy): string {
        sort($held, SORT_STRING);
        $html = '<p><strong>Abilities in force (' . count($held) . ')</strong></p><p>' . (implode(' ', array_map(static fn($cap) => '<code>' . esc_html($cap) . '</code>', $held)) ?: 'None') . '</p>';
        foreach (['grant' => 'Added by the rules', 'deny' => 'Removed by the rules'] as $key => $label) {
            if ($policy[$key]) {
                $html .= '<p><strong>' . $label . '</strong></p><p>' . implode(' ', array_map(static fn($cap) => '<code>' . esc_html($cap) . '</code>', $policy[$key])) . '</p>';
            }
        }
        $json = (string) wp_json_encode($policy, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        return $html . CodeDisplay::render($json, ['language' => 'json', 'title' => 'Rules in force as a JSON file', 'max_height' => 0])
            . Guide::download($json, 'ai-policy.json', 'Download these rules as a JSON file');
    }

    /** Use one form for a new role and for a change to an existing one. */
    public static function editor(string $slug = '', array $role = []): string {
        $prefix = $slug === '' ? 'hws-ai-new' : 'hws-ai-edit-' . $slug;
        $bases = array_map(static fn($label) => [$label, 0], Roles::bases());
        if ($slug === Roles::ADMIN) {
            $bases = array_intersect_key($bases, ['administrator' => true]);
        }
        $example = $slug === '' ? '<div class="hws-ai-example">' . Guide::download(Guide::example('txt'), 'ai-hipaa.txt', 'Download the example file')
            . '<p class="hpc-small">The example hides patient records, forms and personal details. It is a starting point, not a compliance guarantee.</p></div>' : '';
        return FormView::open($prefix, $slug === '' ? 'Create an AI role' : 'Edit ' . $role['name'])
            . FormView::field($prefix, 'name', 'Role name', FormView::input('text', $role['name'] ?? '', 'required maxlength="80"'), 'For example: Content assistant.')
            . FormView::field($prefix, 'base', 'Starting role', FormView::select($bases, $role['base'] ?? 'editor'), 'The AI begins with everything this WordPress role can do. Permanent limits always apply.')
            . FormView::field($prefix, 'policy', 'Rules file (optional)', FormView::input('file', '', 'accept=".json,.txt,application/json,text/plain"'),
                $slug === '' ? 'A .json or .txt file with block rules. You can also leave this empty, create the role, open it and type the rules there.' : 'Choose a file to replace all block rules above. Leave this empty to keep them.', $example)
            . FormView::close($slug === '' ? 'create' : 'edit', $slug === '' ? 'Create role' : 'Save role', $slug === '' ? 'Creating…' : 'Saving…', $slug, count($role['history'] ?? []));
    }

    /** List earlier versions, newest first, each with its rules and a way back. */
    private static function history(string $slug, array $role, int $number): string {
        if ($number < 2) {
            return '<p>No earlier versions yet. Every change to this role is kept here.</p>';
        }
        $html = '';
        foreach (array_reverse(array_slice($role['history'], 0, -1), true) as $index => $revision) {
            $version = $index + 1;
            $body = '<p>Saved by ' . esc_html($revision['actor']) . '<br>' . self::time((int) $revision['time'])
                . ($revision['source'] ? '<br>Restored from version ' . (int) $revision['source'] : '') . '</p>' . self::file($revision)
                . FormView::open('hws-ai-restore-' . $slug . '-' . $version, 'Restore version ' . $version) . '<input type="hidden" name="source" value="' . $version . '">'
                . '<p>Restoring adds a new version with these rules. The role keeps its name and starting role.</p>'
                . FormView::close('restore', 'Restore version ' . $version, 'Restoring…', $slug, $number, 'hpc-button secondary');
            $html .= self::fold('Version ' . $version . ': ' . lcfirst(self::source($revision)), $body);
        }
        return $html;
    }

    /** Offer deletion only when nobody would lose access. */
    private static function remove(string $slug, array $role, int $number, int $users): string {
        if ($users) {
            return '<p>' . esc_html(sprintf(_n('%d user still has this role.', '%d users still have this role.', $users, 'hws-base-tools'), $users))
                . ' Give them another role or remove their restriction first, then come back.</p><p><a class="hpc-button secondary" href="#hws-ai-users">Open the restricted users</a></p>';
        }
        return FormView::open('hws-ai-delete-' . $slug, 'Delete ' . $role['name']) . '<p>This removes the role, its block rules and every earlier version. It cannot be undone.</p>'
            . FormView::close('delete', 'Delete role', 'Deleting…', $slug, $number, 'hpc-button danger');
    }

    /** Reuse Core's fold for every secondary part of a role. */
    private static function fold(string $title, string $body): string {
        return CoreUi::collapsible(['title' => $title, 'body_html' => $body, 'query_state' => false, 'class' => 'hws-ai-fold']);
    }

    /** Give the date in the site's own format, with the exact moment for software that reads it. */
    public static function time(int $time): string {
        return '<time datetime="' . esc_attr(gmdate('c', $time)) . '">' . esc_html(wp_date(get_option('date_format') . ', ' . get_option('time_format'), $time)) . '</time>';
    }
}
