<?php

declare(strict_types=1);

namespace Cosmira\Lua;

use InvalidArgumentException;

/** @internal */
final readonly class Statement
{
    /**
     * Keep nested blocks separate until the surrounding loop context is known.
     */
    private function __construct(
        /**
         * Opening line or complete source for a simple statement.
         */
        private string|Layout $head,
        /**
         * Nested statements rendered one indentation level deeper.
         */
        private ?Block $body = null,
        /**
         * Closing keyword or the condition of a repeat loop.
         */
        private string|Layout $tail = 'end',
        /**
         * Optional branch taken when the condition is false or nil.
         */
        private ?Block $otherwise = null,
        /**
         * Control flow used to validate block endings and loop exits.
         */
        private StatementKind $kind = StatementKind::Simple,
    ) {}

    /**
     * Insert trusted Lua statements whose syntax and control flow the caller owns.
     */
    public static function raw(string|Layout $code): self
    {
        return new self($code);
    }

    /**
     * Bind an encoded value to a new local identifier.
     */
    public static function local(string $name, mixed $value = null): self
    {
        $local = 'local '.Identifier::validate($name).' = ';

        return new self(Layout::line($local, Expression::value($value), ';'));
    }

    /**
     * Preserve the distinction between returning no values and returning nil.
     */
    public static function return(mixed ...$values): self
    {
        if ($values === []) {
            return new self('return;', kind: StatementKind::Return);
        }

        $expressions = array_map(Expression::value(...), $values);
        if (count($expressions) === 1) {
            $source = Layout::line('return ', reset($expressions), ';');

            return new self($source, kind: StatementKind::Return);
        }

        $inline = implode(', ', $expressions);
        $source = Layout::fits($inline)
            ? 'return '.$inline.';'
            : Layout::stack('return', Layout::line(Layout::commaLines($expressions), ';'));

        return new self($source, kind: StatementKind::Return);
    }

    /**
     * Mark a loop exit for validation in the enclosing function.
     */
    public static function break(): self
    {
        return new self('break;', kind: StatementKind::Break);
    }

    /**
     * Normalize line endings and prefix every line to keep the text inert.
     */
    public static function comment(string $text): self
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $text));

        $comments = array_map(fn (string $line) => '-- '.$line, $lines);

        return new self(new Layout($comments), kind: StatementKind::Comment);
    }

    /**
     * Attach an optional else block to a runtime condition.
     */
    public static function if(Expression $condition, Block $then, ?Block $otherwise = null): self
    {
        return new self(Layout::line('if ', $condition, ' then'), $then, otherwise: $otherwise);
    }

    /**
     * Check the condition before entering the loop body.
     */
    public static function while(Expression $condition, Block $body): self
    {
        return self::loop(Layout::line('while ', $condition), $body);
    }

    /**
     * Place the termination condition after the body so it can read loop locals.
     */
    public static function repeat(Block $body, Expression $until): self
    {
        $tail = Layout::line('until ', $until, ';');

        return new self('repeat', $body, $tail, kind: StatementKind::Loop);
    }

    /**
     * Emit the initial value, inclusive limit and step in Lua's numeric loop order.
     */
    public static function forRange(
        string $name,
        mixed $from,
        mixed $to,
        Block $body,
        mixed $step = 1,
    ): self {
        $variable = Identifier::validate($name);
        $header = Layout::line(
            'for '.$variable.' = ',
            Expression::value($from), ', ',
            Expression::value($to), ', ',
            Expression::value($step),
        );

        return self::loop($header, $body);
    }

    /**
     * Bind at least one variable to the iterator's results.
     *
     * @param array<array-key, string> $names
     */
    public static function forEach(array $names, Expression $iterator, Block $body): self
    {
        if ($names === []) {
            throw new InvalidArgumentException('A generic for loop needs at least one variable.');
        }

        $variables = Identifier::parameters($names);

        return self::loop(Layout::line('for '.$variables.' in ', $iterator), $body);
    }

    /**
     * Open a do block that permits break in its body.
     */
    private static function loop(string|Layout $header, Block $body): self
    {
        return new self(Layout::line($header, ' do'), $body, kind: StatementKind::Loop);
    }

    /**
     * Declare a function on a variable or a dotted table path.
     *
     * @param list<string> $parameters
     */
    public static function function(string $name, array $parameters, Block $body): self
    {
        $signature = Expression::name($name).'('.Identifier::parameters($parameters).')';

        return new self('function '.$signature, $body, kind: StatementKind::Function);
    }

    /**
     * Restrict the declaration to a single local identifier.
     *
     * @param list<string> $parameters
     */
    public static function localFunction(string $name, array $parameters, Block $body): self
    {
        $signature = Identifier::validate($name).'('.Identifier::parameters($parameters).')';

        return new self('local function '.$signature, $body, kind: StatementKind::Function);
    }

    /**
     * Enclose a block in do and end without introducing a loop.
     */
    public static function scope(Block $body): self
    {
        return new self('do', $body);
    }

    /**
     * Keep comments with the section they introduce and group adjacent simple statements.
     */
    public function startsSectionAfter(self $previous): bool
    {
        if ($previous->kind === StatementKind::Comment) {
            return false;
        }

        return $this->kind === StatementKind::Comment
            || $this->kind === StatementKind::Return
            || $this->isMultiline()
            || $previous->isMultiline();
    }

    /**
     * Include assignments of anonymous functions and expanded tables as well as blocks.
     */
    private function isMultiline(): bool
    {
        return $this->body !== null || str_contains((string) $this->head, "\n");
    }

    /**
     * Reject unreachable statements before they enter the block.
     */
    public function assertCanContinue(): void
    {
        if (in_array($this->kind, [StatementKind::Return, StatementKind::Break], true)) {
            throw new InvalidArgumentException(
                'return and break must be the final statement in a block.',
            );
        }
    }

    /**
     * Propagate loop scope through branches and reset it at function boundaries.
     *
     * @internal
     */
    public function render(?StatementKind $scope): string|Layout
    {
        if ($this->kind === StatementKind::Break && $scope !== StatementKind::Loop) {
            throw new InvalidArgumentException('break must be inside a loop in the same function.');
        }

        if ($this->body === null) {
            return $this->head;
        }

        $bodyScope = match ($this->kind) {
            StatementKind::Loop, StatementKind::Function => $this->kind,
            default                                      => $scope,
        };

        $parts = [$this->head, $this->body->renderIndented($bodyScope)];

        if ($this->otherwise !== null) {
            $parts[] = 'else';
            $parts[] = $this->otherwise->renderIndented($scope);
        }

        $parts[] = $this->tail;

        return Layout::stack(...$parts);
    }
}
