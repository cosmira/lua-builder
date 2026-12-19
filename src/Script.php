<?php

declare(strict_types=1);

namespace Cosmira\Lua;

use InvalidArgumentException;
use Stringable;

/** A mutable script builder. Expressions and the assembled blocks are immutable. */
final class Script implements Stringable
{
    /**
     * Statements collected since this script was created.
     *
     * @var list<Statement>
     */
    private array $statements = [];

    /**
     * Declare a local variable, defaulting to nil.
     */
    public function local(string $name, mixed $value = null): self
    {
        return $this->add(Statement::local($name, $value));
    }

    /**
     * Assign to an existing reference without introducing a local binding.
     */
    public function set(string|Expression $variable, mixed $value): self
    {
        $reference = is_string($variable) ? Lua::var($variable) : $variable;

        return $this->add($reference->assign($value));
    }

    /**
     * Emit a standalone function call and discard its results.
     */
    public function call(string|Expression $function, mixed ...$arguments): self
    {
        $reference = is_string($function) ? Lua::var($function) : $function;

        return $this->add($reference->call(...$arguments)->statement());
    }

    /**
     * Invoke a receiver method with Lua's implicit self argument.
     */
    public function method(Expression $receiver, string $method, mixed ...$arguments): self
    {
        return $this->add($receiver->method($method, ...$arguments)->statement());
    }

    /**
     * Finish the current block with zero or more return values.
     */
    public function return(mixed ...$values): self
    {
        return $this->add(Statement::return(...$values));
    }

    /**
     * Add a line comment for every line of the supplied text.
     */
    public function comment(string $text): self
    {
        return $this->add(Statement::comment($text));
    }

    /**
     * End the current block with an exit from the innermost loop.
     */
    public function break(): self
    {
        return $this->add(Statement::break());
    }

    /**
     * Build both branches now and let Lua select one at runtime.
     *
     * @param callable(self): mixed        $then
     * @param (callable(self): mixed)|null $otherwise
     */
    public function if(Expression $condition, callable $then, ?callable $otherwise = null): self
    {
        return $this->add(Statement::if(
            $condition,
            self::body($then),
            $otherwise === null ? null : self::body($otherwise),
        ));
    }

    /**
     * Test the condition before each iteration.
     *
     * @param callable(self): mixed $body
     */
    public function while(Expression $condition, callable $body): self
    {
        return $this->add(Statement::while($condition, self::body($body)));
    }

    /**
     * Run the body at least once and stop when the condition becomes truthy.
     *
     * @param callable(self): mixed $body
     */
    public function repeat(callable $body, Expression $until): self
    {
        return $this->add(Statement::repeat(self::body($body), $until));
    }

    /**
     * Iterate over inclusive numeric bounds with the range's signed step.
     *
     * @param callable(self): mixed $body
     */
    public function for(string $variable, Range $range, callable $body): self
    {
        return $this->add(Statement::forRange(
            $variable,
            $range->from,
            $range->to,
            self::body($body),
            $range->step,
        ));
    }

    /**
     * Bind each result from the Lua iterator to its corresponding loop variable.
     *
     * @param array<array-key, string> $variables
     * @param callable(self): mixed    $body
     */
    public function forEach(array $variables, Expression $iterator, callable $body): self
    {
        return $this->add(Statement::forEach($variables, $iterator, self::body($body)));
    }

    /**
     * Declare a named function, allowing a dotted path into an existing table.
     *
     * @param list<string>          $parameters
     * @param callable(self): mixed $body
     */
    public function function(string $name, array $parameters, callable $body): self
    {
        return $this->add(Statement::function($name, $parameters, self::body($body)));
    }

    /**
     * Declare a function visible only within the enclosing lexical scope.
     *
     * @param list<string>          $parameters
     * @param callable(self): mixed $body
     */
    public function localFunction(string $name, array $parameters, callable $body): self
    {
        return $this->add(Statement::localFunction($name, $parameters, self::body($body)));
    }

    /**
     * Limit the lifetime of local variables to a nested do block.
     *
     * @param callable(self): mixed $body
     */
    public function scope(callable $body): self
    {
        return $this->add(Statement::scope(self::body($body)));
    }

    /**
     * Insert trusted Lua statements without validation or escaping.
     */
    public function raw(string $source): self
    {
        return $this->add(Statement::raw($source));
    }

    /**
     * Validate and render the current statements without consuming them.
     */
    public function toLua(): string
    {
        return $this->toBlock()->toLua();
    }

    /**
     * Render the script when PHP needs a string.
     */
    public function __toString(): string
    {
        return $this->toLua();
    }

    /**
     * Take an immutable snapshot of the statements accumulated so far.
     *
     * @internal
     */
    public function toBlock(): Block
    {
        return new Block(...$this->statements);
    }

    /**
     * Run the callback once on a fresh builder and freeze its statements.
     *
     * @param callable(self): mixed $callback
     */
    private static function body(callable $callback): Block
    {
        $script = new self;
        $callback($script);

        return $script->toBlock();
    }

    /**
     * Reject unreachable statements before changing the builder.
     */
    private function add(Statement $statement): self
    {
        $last = $this->statements[count($this->statements) - 1] ?? null;

        if ($last?->terminatesBlock()) {
            throw new InvalidArgumentException(
                'return and break must be the final statement in a block.',
            );
        }

        $this->statements[] = $statement;

        return $this;
    }
}
