<?php

declare(strict_types=1);

namespace Cosmira\Lua;

use InvalidArgumentException;
use Stringable;

/** @internal */
final readonly class Block implements Stringable
{
    /**
     * Validated statements in their original execution order.
     *
     * @var list<Statement>
     */
    private array $statements;

    /**
     * Reject statements after a return or break before freezing the block.
     */
    public function __construct(Statement ...$statements)
    {
        $terminated = false;

        foreach ($statements as $statement) {
            if ($terminated) {
                throw new InvalidArgumentException(
                    'return and break must be the final statement in a block.',
                );
            }

            $terminated = $statement->terminatesBlock();
        }

        $this->statements = array_values($statements);
    }

    /**
     * Create a new block and validate the join with the existing statements.
     */
    public function append(Statement ...$statements): self
    {
        return new self(...[...$this->statements, ...$statements]);
    }

    /**
     * Render a standalone block where break requires an enclosing loop.
     */
    public function toLua(): string
    {
        return $this->render(false);
    }

    /**
     * Include the final newline when the block contains statements.
     */
    public function __toString(): string
    {
        return $this->toLua();
    }

    /**
     * Indent each nonempty line by one level for a nested body.
     *
     * @internal
     */
    public function renderIndented(bool $insideLoop): string
    {
        return (string) preg_replace('/^(.+)/m', '    $1', $this->render($insideLoop));
    }

    /**
     * Pass the enclosing loop context to each statement in source order.
     */
    private function render(bool $insideLoop): string
    {
        return implode('', array_map(
            static fn (Statement $statement): string => $statement->render($insideLoop),
            $this->statements,
        ));
    }
}
