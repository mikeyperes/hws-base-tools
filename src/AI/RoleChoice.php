<?php
/** Give every role in the AI forms a neutral code, and turn a returned code back into its role. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

// Summary: Send a short code instead of a role's identifier in every AI form.
// Issue: Server firewalls refuse a request with a role field containing the word "administrator". The ready-made role
// is called hws_ai_administrator, so creating, restricting and changing its users failed before WordPress saw them.
// Solution: The code is worked out from the identifier, so saved identifiers stay as they are and nothing new is stored.
// Renaming the field alone would last only until a firewall checks the new name too.
// Test: tests/ai-accounts.php, "AI form".
/** Only the browser's forms use codes. Server commands and stored settings keep the identifiers. */
final class RoleChoice {
    /** The form fields that name a role. */
    private const FIELDS = ['role', 'base'];

    /** Return the code of one choice: an AI role, an ordinary role, or an ordinary role offered as a typical one. */
    public static function code(string $choice): string {
        return $choice === '' ? '' : 'r' . substr(hash('sha256', $choice), 0, 20);
    }

    /** Replace the codes in a submitted form. A code that matches nothing on this site becomes empty, which every save refuses. */
    public static function read(array $input): array {
        $bases = array_keys(Roles::bases());
        $known = [];
        foreach ([...array_keys(Roles::all()), ...$bases, ...array_map(static fn($base) => Roles::TYPICAL . $base, $bases)] as $choice) {
            $known[self::code((string) $choice)] = (string) $choice;
        }
        foreach (self::FIELDS as $field) {
            if (isset($input[$field])) {
                $input[$field] = $known[(string) $input[$field]] ?? '';
            }
        }
        return $input;
    }
}
