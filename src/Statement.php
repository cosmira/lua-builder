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
         *
         * @var non-empty-list<string>
         */
        private array $head,
        /**
         * Nested statements rendered one indentation level deeper.
         */
        private ?Block $body = null,
        /**
         * Closing keyword or the condition of a repeat loop.
         *
         * @var non-empty-list<string>
         */
        private array $tail = ['end'],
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
    public static function raw(string $code): self
    {
        return new self([$code]);
    }

    /**
     * Terminate an assignment or a standalone call.
     *
     * @param non-empty-list<string> $lines
     */
    public static function simple(array $lines): self
    {
        return new self(Layout::wrap('', $lines, ';'));
    }

    /**
     * Bind an encoded value to a new local identifier.
     */
    public static function local(string $name, mixed $value = null): self
    {
        $local = 'local '.Identifier::validate($name).' = ';

        return new self(Layout::wrap($local, Literal::encode($value), ';'));
    }

    /**
     * Preserve the distinction between returning no values and returning nil.
     */
    public static function return(mixed ...$values): self
    {
        if ($values === []) {
            return new self(['return;'], kind: StatementKind::Return);
        }

        $items = array_map(Literal::encode(...), $values);
        if (count($items) === 1) {
            $source = Layout::wrap('return ', reset($items), ';');
        } else {
            $inline = Layout::inline($items, ', ');
            $source = $inline === null
                ? Layout::wrap('', ['return', ...Layout::commaLines($items)], ';')
                : ['return '.$inline.';'];
        }

        return new self($source, kind: StatementKind::Return);
    }

    /**
     * Mark a loop exit for validation in the enclosing function.
     */
    public static function break(): self
    {
        return new self(['break;'], kind: StatementKind::Break);
    }

    /**
     * Normalize line endings and prefix every line to keep the text inert.
     */
    public static function comment(string $text): self
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $text));

        $comments = array_map(fn (string $line) => '-- '.$line, $lines);

        return new self($comments, kind: StatementKind::Comment);
    }

    /**
     * Attach an optional else block to a runtime condition.
     */
    public static function if(Expression $condition, Block $then, ?Block $otherwise = null): self
    {
        $header = Layout::wrap('if ', $condition->layout(), ' then');

        return new self($header, $then, otherwise: $otherwise);
    }

    /**
     * Check the condition before entering the loop body.
     */
    public static function while(Expression $condition, Block $body): self
    {
        return self::loop(Layout::wrap('while ', $condition->layout(), ''), $body);
    }

    /**
     * Place the termination condition after the body so it can read loop locals.
     */
    public static function repeat(Block $body, Expression $until): self
    {
        $tail = Layout::wrap('until ', $until->layout(), ';');

        return new self(['repeat'], $body, $tail, kind: StatementKind::Loop);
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
        $bounds = Layout::join(Literal::encode($from), ', ', Literal::encode($to));
        $bounds = Layout::join($bounds, ', ', Literal::encode($step));
        $header = Layout::wrap('for '.$variable.' = ', $bounds, '');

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

        return self::loop(Layout::wrap('for '.$variables.' in ', $iterator->layout(), ''), $body);
    }

    /**
     * Open a do block that permits break in its body.
     *
     * @param non-empty-list<string> $header
     */
    private static function loop(array $header, Block $body): self
    {
        return new self(Layout::wrap('', $header, ' do'), $body, kind: StatementKind::Loop);
    }

    /**
     * Declare a function on a variable or a dotted table path.
     *
     * @param list<string> $parameters
     */
    public static function function(string $name, array $parameters, Block $body): self
    {
        $signature = Expression::name($name).'('.Identifier::parameters($parameters).')';

        return new self(['function '.$signature], $body, kind: StatementKind::Function);
    }

    /**
     * Restrict the declaration to a single local identifier.
     *
     * @param list<string> $parameters
     */
    public static function localFunction(string $name, array $parameters, Block $body): self
    {
        $signature = Identifier::validate($name).'('.Identifier::parameters($parameters).')';

        return new self(['local function '.$signature], $body, kind: StatementKind::Function);
    }

    /**
     * Enclose a block in do and end without introducing a loop.
     */
    public static function scope(Block $body): self
    {
        return new self(['do'], $body);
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
        return $this->body !== null || count($this->head) > 1 || str_contains($this->head[0], "\n");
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
     *
     * @return non-empty-list<string>
     */
    public function render(?StatementKind $scope): array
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

        $lines = [...$this->head, ...$this->body->renderIndented($bodyScope)];

        if ($this->otherwise !== null) {
            $lines[] = 'else';
            array_push($lines, ...$this->otherwise->renderIndented($scope));
        }

        array_push($lines, ...$this->tail);

        return $lines;
    }
}
