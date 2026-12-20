<?php

declare(strict_types=1);

namespace Cosmira\Lua;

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
        $previous = null;

        foreach ($statements as $statement) {
            $previous?->assertCanContinue();
            $previous = $statement;
        }

        $this->statements = array_values($statements);
    }

    /**
     * Run a callback once on a fresh script and freeze its statements.
     *
     * @param callable(Script): mixed $callback
     */
    public static function capture(callable $callback): self
    {
        $script = new Script;
        $callback($script);

        return $script->toBlock();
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
        return $this->statements === [] ? '' : implode("\n", $this->render())."\n";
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
     *
     * @return list<string>
     */
    public function renderIndented(?StatementKind $scope = null): array
    {
        return Layout::indent($this->render($scope));
    }

    /**
     * Pass the enclosing loop context to each statement in source order.
     *
     * @return list<string>
     */
    private function render(?StatementKind $scope = null): array
    {
        $source = [];
        $previous = null;

        foreach ($this->statements as $statement) {
            if ($previous !== null && $statement->startsSectionAfter($previous)) {
                $source[] = '';
            }

            array_push($source, ...$statement->render($scope));
            $previous = $statement;
        }

        return $source;
    }
}
