<?php
/** Carry a refused value together with the form field it belongs to. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

/** The screen shows each line directly under the named field. */
final class FieldError extends \InvalidArgumentException {
    /** @var string[] One readable problem per line. */
    public readonly array $lines;

    /** Accept one problem or several, and keep the joined text for callers that only read the message. */
    public function __construct(public readonly string $field, string|array $lines) {
        $this->lines = array_values((array) $lines);
        parent::__construct(implode("\n", $this->lines));
    }
}
