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
            return '<p>Nothing yet. Switching AI access, role changes, restricted users, app keys and emailed sign-in details will be listed here.</p>';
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
            'AI access switched on' => "$who switched AI access on",
            'AI access switched off' => "$who switched AI access off",
            'AI user restricted' => "$who restricted the user " . self::account((int) ($data['id'] ?? 0)) . " with the role $role",
            'AI user role changed' => "$who changed the user " . self::account((int) ($data['id'] ?? 0)) . " to the role $role",
            'AI restriction removed' => "$who removed the restriction from " . self::account((int) ($data['id'] ?? 0)) . " and gave back the role $role",
            'AI app key created' => "$who created an app key for " . self::account((int) ($data['id'] ?? 0)),
            'AI app key deleted' => "$who deleted an app key of " . self::account((int) ($data['id'] ?? 0)),
            'AI app keys could not be deleted' => 'The app keys of ' . self::account((int) ($data['id'] ?? 0)) . ' could not be deleted when it left its AI role. They no longer work',
            'AI role created' => "$who created the role $role",
            'AI role changed' => "$who changed the role $role",
            'AI role deleted' => "$who deleted the role $role",
            'AI block rules saved' => "$who saved the block rules of the role $role",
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
