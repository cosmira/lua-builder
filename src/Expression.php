<?php

declare(strict_types=1);

namespace Cosmira\Lua;

use InvalidArgumentException;
use Stringable;

final readonly class Expression implements Stringable
{
    /**
     * Track which Lua operations the emitted source can participate in.
     */
    private function __construct(
        /**
         * Builder lines. A raw expression always occupies a single entry.
         *
         * @var non-empty-list<string>
         */
        private array $lines,
        /**
         * Syntax category used to validate assignments and standalone calls.
         */
        private ExpressionKind $kind = ExpressionKind::Value,
    ) {}

    /**
     * Keep expressions intact and encode PHP values as literals.
     */
    public static function value(mixed $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        return new self(Literal::encode($value));
    }

    /**
     * Validate each part of a dotted reference independently.
     */
    public static function name(string $name): self
    {
        $parts = array_map(Identifier::validate(...), explode('.', $name));

        return new self([implode('.', $parts)], ExpressionKind::Reference);
    }

    /**
     * Insert trusted Lua source without validation or escaping.
     */
    public static function raw(string $code): self
    {
        return new self([$code]);
    }

    /**
     * Group conditions without changing the order of evaluation.
     *
     * @internal
     *
     * @param 'and'|'or'                       $operator
     * @param non-empty-array<array-key, self> $conditions
     */
    public static function combine(string $operator, array $conditions): self
    {
        $first = array_shift($conditions);

        if ($conditions === []) {
            return $first;
        }

        $rest = array_map(fn (self $item) => $item->lines, $conditions);

        return new self(Layout::infix($first->lines, $operator, $rest));
    }

    /**
     * Render an anonymous function with a fresh loop context.
     *
     * @param list<string> $parameters
     */
    public static function function(array $parameters, Block $body): self
    {
        $names = Identifier::parameters($parameters);

        return new self(['function ('.$names.')', ...$body->renderIndented(), 'end']);
    }

    /**
     * Access a field by identifier using dot syntax.
     */
    public function field(string $name): self
    {
        $field = Layout::wrap('', $this->prefix(), '.'.Identifier::validate($name));

        return new self($field, ExpressionKind::Reference);
    }

    /**
     * Select an assignable table entry using a literal key or a Lua expression.
     */
    public function index(mixed $key): self
    {
        if ($key === null) {
            throw new InvalidArgumentException('A table key cannot be nil.');
        }

        $index = Literal::encode($key);

        // Separate the subscript from a Lua long string's opening bracket.
        if (str_starts_with($index[0], '[')) {
            $index = Layout::wrap(' ', $index, ' ');
        }

        $field = Layout::join($this->prefix(), '[', Layout::wrap('', $index, ']'));

        return new self($field, ExpressionKind::Reference);
    }

    /**
     * Invoke this expression and keep its result available to the enclosing expression.
     */
    public function call(mixed ...$arguments): self
    {
        return $this->invoke($this->prefix(), $arguments);
    }

    /**
     * Use colon syntax so Lua passes the receiver as the implicit first argument.
     */
    public function method(string $name, mixed ...$arguments): self
    {
        $method = Layout::wrap('', $this->prefix(), ':'.Identifier::validate($name));

        return $this->invoke($method, $arguments);
    }

    /**
     * Group the operation and protect negative bases from exponentiation precedence.
     *
     * @internal
     */
    public function binary(string $operator, mixed $right): self
    {
        $operators = [
            '+', '-', '*', '/', '%', '^', '..',
            '<', '>', '<=', '>=', '==', '~=', 'and', 'or',
        ];

        if (! in_array($operator, $operators, true)) {
            throw new InvalidArgumentException('Unsupported Lua binary operator: '.$operator);
        }

        $left = str_starts_with($this->lines[0], '-')
            ? Layout::wrap('(', $this->lines, ')')
            : $this->lines;

        return new self(Layout::infix($left, $operator, [Literal::encode($right)]));
    }

    /**
     * Apply a prefix operator with spacing that prevents accidental Lua comments.
     *
     * @internal
     */
    public function unary(string $operator): self
    {
        if (! in_array($operator, ['-', 'not', '#'], true)) {
            throw new InvalidArgumentException('Unsupported Lua unary operator: '.$operator);
        }

        return new self(Layout::wrap('('.$operator.' ', $this->lines, ')'));
    }

    /**
     * Add the right operand to the current expression at runtime.
     */
    public function add(mixed $value): self
    {
        return $this->binary('+', $value);
    }

    /**
     * Subtract the right operand from the current expression.
     */
    public function subtract(mixed $value): self
    {
        return $this->binary('-', $value);
    }

    /**
     * Multiply the grouped expression by the supplied factor.
     */
    public function multiply(mixed $value): self
    {
        return $this->binary('*', $value);
    }

    /**
     * Generate Lua division with the current expression as the dividend.
     */
    public function divide(mixed $value): self
    {
        return $this->binary('/', $value);
    }

    /**
     * Compute the remainder using Lua's floor division convention.
     */
    public function modulo(mixed $value): self
    {
        return $this->binary('%', $value);
    }

    /**
     * Raise the current expression to the supplied exponent.
     */
    public function power(mixed $value): self
    {
        return $this->binary('^', $value);
    }

    /**
     * Join operands with the Lua concatenation operator.
     */
    public function concat(mixed $value): self
    {
        return $this->binary('..', $value);
    }

    /**
     * Test whether the current value falls below an exclusive upper bound.
     */
    public function lessThan(mixed $value): self
    {
        return $this->binary('<', $value);
    }

    /**
     * Test whether the current value exceeds an exclusive lower bound.
     */
    public function greaterThan(mixed $value): self
    {
        return $this->binary('>', $value);
    }

    /**
     * Test an inclusive upper bound in Lua.
     */
    public function lessThanOrEqual(mixed $value): self
    {
        return $this->binary('<=', $value);
    }

    /**
     * Test an inclusive lower bound in Lua.
     */
    public function greaterThanOrEqual(mixed $value): self
    {
        return $this->binary('>=', $value);
    }

    /**
     * Compare operands using Lua equality semantics.
     */
    public function equals(mixed $value): self
    {
        return $this->binary('==', $value);
    }

    /**
     * Generate Lua's ~= comparison without evaluating either operand in PHP.
     */
    public function notEquals(mixed $value): self
    {
        return $this->binary('~=', $value);
    }

    /**
     * Evaluate the right operand only when the left operand is truthy.
     */
    public function and(mixed $value): self
    {
        return $this->binary('and', $value);
    }

    /**
     * Use the right operand as a fallback for false or nil.
     */
    public function or(mixed $value): self
    {
        return $this->binary('or', $value);
    }

    /**
     * Reverse the sign of the grouped expression.
     */
    public function negate(): self
    {
        return $this->unary('-');
    }

    /**
     * Convert Lua truthiness to the opposite boolean.
     */
    public function not(): self
    {
        return $this->unary('not');
    }

    /**
     * Measure a string in bytes or apply Lua's length operator to a table.
     */
    public function length(): self
    {
        return $this->unary('#');
    }

    /**
     * Allow writes only to variables and table entries.
     *
     * @internal
     */
    public function assign(mixed $value): Statement
    {
        if ($this->kind !== ExpressionKind::Reference) {
            throw new InvalidArgumentException('Only a variable or table field can be assigned.');
        }

        return Statement::simple(Layout::join($this->lines, ' = ', Literal::encode($value)));
    }

    /**
     * Emit a standalone call and discard its return values.
     *
     * @internal
     */
    public function statement(): Statement
    {
        if ($this->kind !== ExpressionKind::Call) {
            throw new InvalidArgumentException('Only a function call can be used as a statement.');
        }

        return Statement::simple($this->lines);
    }

    /**
     * Keep builder line breaks separate from newlines inside raw Lua.
     *
     * @internal
     *
     * @return non-empty-list<string>
     */
    public function layout(): array
    {
        return $this->lines;
    }

    /**
     * Return the expression source without a statement terminator.
     */
    public function toLua(): string
    {
        return implode("\n", $this->lines);
    }

    /**
     * Embed the expression directly in a larger Lua fragment.
     */
    public function __toString(): string
    {
        return $this->toLua();
    }

    /**
     * Wrap values that need parentheses before a call or field access.
     *
     * @return non-empty-list<string>
     */
    private function prefix(): array
    {
        return $this->kind === ExpressionKind::Value
            ? Layout::wrap('(', $this->lines, ')')
            : $this->lines;
    }

    /**
     * Encode call arguments in order, preserving embedded Lua expressions.
     *
     * @param non-empty-list<string>  $target
     * @param array<array-key, mixed> $arguments
     */
    private function invoke(array $target, array $arguments): self
    {
        $items = array_map(Literal::encode(...), $arguments);
        $args = count($items) === 1 ? reset($items) : Layout::sequence($items);

        $call = Layout::join($target, '(', Layout::wrap('', $args, ')'));

        return new self($call, ExpressionKind::Call);
    }
}
