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
        private string $head,
        /**
         * Nested statements rendered one indentation level deeper.
         */
        private ?Block $body = null,
        /**
         * Closing keyword or the condition of a repeat loop.
         */
        private string $tail = 'end',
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
        return new self($code);
    }

    /**
     * Bind an encoded value to a new local identifier.
     */
    public static function local(string $name, mixed $value = null): self
    {
        return new self('local '.Identifier::validate($name).' = '.Expression::value($value).';');
    }

    /**
     * Preserve the distinction between returning no values and returning nil.
     */
    public static function return(mixed ...$values): self
    {
        $code = implode(', ', array_map(Expression::value(...), $values));

        $source = $values === [] ? 'return;' : 'return '.$code.';';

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

        return new self('-- '.implode("\n-- ", $lines));
    }

    /**
     * Attach an optional else block to a runtime condition.
     */
    public static function if(Expression $condition, Block $then, ?Block $otherwise = null): self
    {
        return new self('if '.$condition.' then', $then, otherwise: $otherwise);
    }

    /**
     * Check the condition before entering the loop body.
     */
    public static function while(Expression $condition, Block $body): self
    {
        return self::loop('while '.$condition, $body);
    }

    /**
     * Place the termination condition after the body so it can read loop locals.
     */
    public static function repeat(Block $body, Expression $until): self
    {
        return new self('repeat', $body, 'until '.$until.';', kind: StatementKind::Loop);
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
        $bounds = implode(', ', array_map(Expression::value(...), [$from, $to, $step]));

        return self::loop('for '.$variable.' = '.$bounds, $body);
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

        return self::loop('for '.Identifier::parameters($names).' in '.$iterator, $body);
    }

    /**
     * Open a do block that permits break in its body.
     */
    private static function loop(string $header, Block $body): self
    {
        return new self($header.' do', $body, kind: StatementKind::Loop);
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
     * Identify statements that Lua requires to appear last in their block.
     *
     * @internal
     */
    public function terminatesBlock(): bool
    {
        return in_array($this->kind, [StatementKind::Return, StatementKind::Break], true);
    }

    /**
     * Propagate loop scope through branches and reset it at function boundaries.
     *
     * @internal
     */
    public function render(bool $insideLoop): string
    {
        if ($this->kind === StatementKind::Break && ! $insideLoop) {
            throw new InvalidArgumentException('break must be inside a loop in the same function.');
        }

        if ($this->body === null) {
            return $this->head."\n";
        }

        $bodyInsideLoop = match ($this->kind) {
            StatementKind::Loop     => true,
            StatementKind::Function => false,
            default                 => $insideLoop,
        };

        $code = $this->head."\n".$this->body->renderIndented($bodyInsideLoop);

        if ($this->otherwise !== null) {
            $code .= "else\n".$this->otherwise->renderIndented($insideLoop);
        }

        return $code.$this->tail."\n";
    }
}
