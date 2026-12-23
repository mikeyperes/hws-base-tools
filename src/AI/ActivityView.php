<?php
/** Turn the AI activity record into sentences. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

use Hexa\PluginCore\ActivityLog\ActivityLogEntry;
use Hexa\PluginCore\WpAdminComponents\CoreUi;

/** The newest entries are visible. Older ones stay in a fold. */
final class ActivityView {
    private const VISIBLE = 10;

    /** List the newest events first. */
    public static function html(): string {
        $entries = array_reverse(Roles::logger()->all());
        if (!$entries) {
            return '<p>Nothing yet. Role changes, new users and emailed sign-in details will be listed here.</p>';
        }
        $html = self::rows(array_slice($entries, 0, self::VISIBLE));
        $older = array_slice($entries, self::VISIBLE);
        return $older ? $html . CoreUi::collapsible(['title' => 'Older activity (' . count($older) . ')', 'body_html' => self::rows($older), 'query_state' => false, 'class' => 'hws-ai-fold']) : $html;
    }

    /** Give each event its own row with a plain time and the exact one. */
    private static function rows(array $entries): string {
        $html = '<ol class="hws-ai-activity">';
        foreach ($entries as $entry) {
            $time = (int) strtotime((string) $entry->timestamp);
            $age = time() - $time < MINUTE_IN_SECONDS ? 'Just now' : ucfirst(human_time_diff($time)) . ' ago';
            $html .= '<li><strong>' . esc_html(self::sentence($entry)) . '</strong><span>' . esc_html($age) . ', ' . RoleView::time($time) . '</span></li>';
        }
        return $html . '</ol>';
    }

    /** Say who did what. An unknown event keeps its recorded wording. */
    private static function sentence(ActivityLogEntry $entry): string {
        $data = $entry->context;
        $who = $entry->actor ?: 'Someone';
        $role = '“' . ($data['role'] ?? '') . '”';
        return match ($entry->message) {
            'AI role created' => "$who created the role $role",
            'AI role changed' => "$who changed the role $role",
            'AI role deleted' => "$who deleted the role $role",
            'AI restriction file uploaded' => "$who uploaded " . ($data['file'] ?? 'a file') . " to the role $role",
            'AI restriction file restored' => "$who restored version " . (int) ($data['restored_from'] ?? 0) . " of the role $role",
            'AI user created' => "$who created the AI user " . self::account((int) ($data['id'] ?? 0)),
            'AI sign-in details emailed' => "$who emailed sign-in details to " . ($data['address'] ?? 'an address'),
            'AI sign-in email failed' => "$who tried to email sign-in details to " . ($data['address'] ?? 'an address') . ', but the email was not sent',
            default => "$who: " . $entry->message,
        };
    }

    /** Name the account, or say that it is gone. */
    private static function account(int $id): string {
        $user = get_userdata($id);
        return $user ? '“' . $user->user_login . '”' : '(now deleted, number ' . $id . ')';
    }
}
