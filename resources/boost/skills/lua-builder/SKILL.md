---
name: lua-builder
description: Generate or review Lua source from PHP with cosmira/lua-builder. Use for configuration, policy rules, filters, callbacks and migrations from Lua string templates.
---

# Lua Builder

## Return configuration

```php
use Cosmira\Lua\Lua;

$source = Lua::script()->return([
    'name' => $name,
    'enabled' => true,
])->toLua();
```

Use the application’s existing Composer autoloader.
Pass PHP inputs directly. For example, `Lua::call('matches', $filters)` embeds the PHP array.
Use `Lua::var('filters')` only if the Lua runtime defines a variable named `filters`.

Pass PHP strings and arrays directly. The builder quotes strings and escapes bytes.
Use `Lua::text($label)` for readable UTF-8 in generated Lua. Pass binary data and unknown encodings as ordinary PHP strings.
Lists start at 1 in Lua. Other arrays keep their keys. A null value becomes nil and removes the table entry.

## Choose what Lua evaluates

| Intent | PHP |
| --- | --- |
| Read a variable | `Lua::var('score')` |
| Start with a literal | `Lua::value('Hi ')->concat(Lua::var('name'))` |
| Use a function result | `Lua::call('math.max', $score, 0)` |
| Emit a statement | `$script->call('print', $score)` |
| Use a method result | `$client->method('read')` where `$client = Lua::var('client')` |
| Emit a method call with self | `$script->method($client, 'send', $message)` |
| Declare a local | `$script->local('count', 0)` |
| Update a variable | `$script->set('count', Lua::var('count')->add(1))` |
| Update an arbitrary key | `$script->set(Lua::var('config')->index($key), $value)` |

Choose identifiers in application code. Use `->field('timeout')` for a known field.
Keep external data out of identifiers and raw source.
For trusted multiline Lua, `raw()` preserves internal whitespace. Use separate calls when each statement needs its own indentation.

Chain operations in evaluation order. Keep the returned expression. Expressions are immutable.
Scripts accumulate statements. Use `(clone $script)->return(...)` for each independent variant.

## Build a function

```php
use Cosmira\Lua\Lua;
use Cosmira\Lua\Script;

$source = Lua::script()
    ->localFunction('label', ['count'], function (Script $lua) {
        $lua->if(
            Lua::var('count')->equals(0),
            fn (Script $lua) => $lua->return('empty'),
        );

        $lua->return('available');
    })
    ->return(Lua::call('label', Lua::var('stock')))
    ->toLua();
```

Use `fn (Script $lua) => $lua->return('pass')` for one statement.
Omit `: void` on arrow functions. PHP implicitly returns the expression.
For several statements, use `function (Script $lua): void { ... }`.

PHP runs each callback once to build a block. Add statements to the supplied Script.
Use an expression for a runtime condition. Pass a third callback to `->if()` for an else block.
End a block after `->return()` or `->break()`. Use break only inside a loop.

## Generate policy rules

Use PHP to select enabled rules and emit actions in order. Let Lua evaluate event data.
Convert models and collections to plain values before building the script.

```php
use Cosmira\Lua\Lua;
use Cosmira\Lua\Script;

$source = Lua::script()
    ->function('process', ['event'], function (Script $lua) use ($rules) {
        foreach ($rules as $rule) {
            if ($rule['enabled']) {
                $lua->if(
                    Lua::call('matches', $rule['filters']),
                    fn (Script $lua) => $lua->call('apply', $rule['id']),
                );
            }
        }
    })
    ->toLua();
```

- Match each host function's name, argument count, order and types. Pass `null` for a required nil argument.
- A parameter belongs to the enclosing function. Forward it only when the called function requires it. Here `process(event)` calls `matches(filters)` and `apply(id)`.
- For a list of expressions, use `Lua::all(...$checks)` (empty passes) or `Lua::any(...$checks)` (empty fails). Keep checks in execution order. If an empty list means unconditional execution, emit the action directly.
- Use `->and()`, `->or()` and `->not()` for Lua conditions. PHP operators evaluate during generation.
- Keep opaque IDs as strings. Use `->index($id)` for a handler key and `Lua::function(['event'], $body)` for its value.
- For optional bounds and ordered actions, see `vendor/cosmira/lua-builder/examples/rules.php`.

## Iterate at runtime

```php
use Cosmira\Lua\Lua;
use Cosmira\Lua\Script;

$source = Lua::script()
    ->forEach(
        ['i', 'item'],
        Lua::call('ipairs', Lua::var('items')),
        fn (Script $lua) => $lua->call('print', Lua::var('item')),
    )
    ->toLua();
```

Use `ipairs` for dense lists. Use `pairs` for maps when order does not matter.
For a numeric loop, import `Cosmira\Lua\Range` and use `$script->for('i', new Range(1, 9, 2), $body)`.

## Check the result

- Use one fluent chain for a single script. Name repeated expressions. Avoid wrappers and mode flags.
- Check unfamiliar operations in `vendor/cosmira/lua-builder/docs/reference.md` before using raw Lua.
- Test the generated source or its behavior in the target Lua runtime. Include a boundary case such as a quoted key, an empty list or equality at a threshold.
