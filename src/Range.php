<?php

declare(strict_types=1);

namespace Cosmira\Lua;

use InvalidArgumentException;

final readonly class Range
{
    /**
     * Define inclusive numeric loop bounds and reject a literal zero step.
     */
    public function __construct(
        /**
         * Initial value of the loop variable.
         */
        public int|float|Expression $from,
        /**
         * Inclusive limit evaluated when the loop starts.
         */
        public int|float|Expression $to,
        /**
         * Increment per iteration, negative for descending loops.
         */
        public int|float|Expression $step = 1,
    ) {
        if ($step === 0 || $step === 0.0) {
            throw new InvalidArgumentException('A numeric for loop step cannot be zero.');
        }
    }
}
