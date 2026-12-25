<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Redactions\Redaction;

/**
 * A strategy of this library, which hands over the redaction that does its work.
 *
 * <p>It lets the logger apply every strategy in one walk of the payload. It is not part of the public
 * contract, and a strategy written outside this library has no reason to implement it.</p>
 */
interface ComposedRedaction extends Redaction
{
    /**
     * Returns the redaction that does the work, free of the strategies wrapped around it.
     *
     * @return Redaction The innermost redaction.
     */
    public function core(): Redaction;
}
