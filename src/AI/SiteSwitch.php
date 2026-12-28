<?php
/** Hold the site's one on/off choice for AI access. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

/** Off locks every AI account and deletes nothing, so switching on again restores them as they were. */
final class SiteSwitch {
    public const OPTION = 'hws_base_tools_ai_enabled';

    /** A site that never made the choice counts as on when it already has AI roles, so an update changes nothing there. */
    public static function on(): bool {
        return Roles::privately(static function (): bool {
            $saved = get_option(self::OPTION, '');
            return $saved === '' ? (bool) Roles::all() : $saved === '1';
        });
    }

    /** Save the choice inside the site's AI lock. Switching on supplies the ready-made role first, so on never means an empty section. */
    public static function change(bool $on): array {
        if ($on === self::on()) {
            return ['on' => $on, 'message' => $on ? 'AI access is already on.' : 'AI access is already off.'];
        }
        if ($on) {
            Roles::ready('administrator');
        }
        if (!update_option(self::OPTION, $on ? '1' : '0', false)) {
            throw new \InvalidArgumentException('AI access could not be switched. Nothing else was changed.');
        }
        Roles::log($on ? 'AI access switched on' : 'AI access switched off', []);
        return ['on' => $on, 'message' => $on ? 'AI access is on.' : 'AI access is off.'];
    }
}
