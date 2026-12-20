# Changelog

## 1.3.1 - 2026-12-20

- Simplify the formatter and speed up generation of large rule sets while preserving generated Lua.
- Add regression coverage for multiline function calls inside grouped conditions.
- Clarify when to pass PHP values directly and when to use `Lua::var()` in the Boost skill.

## 1.3.0 - 2026-12-20

- Use `Lua::text($label)` for readable UTF-8. Ordinary PHP strings still preserve arbitrary bytes.
- Preserve whitespace inside multiline `raw()` fragments. Only the first line receives the surrounding indentation. Use separate calls to indent individual statements.
- Fix table indexing with Lua long strings and preserve string contents after comments with different line endings.
- Update the Boost skill and rules example to cover text encoding, host function arguments and unconditional actions.

## 1.2.0 - 2026-12-20

- Combine conditions with `Lua::all(...$checks)` and `Lua::any(...$checks)`. Lua evaluates them in order and short-circuits. Empty lists yield `true` and `false`, respectively.
- Wrap long expressions, calls, tables and return values. Separate logical sections with blank lines.
- Update the rules example and Boost skill with guidance on condition lists and PHP callbacks.
- Review snapshots that compare generated Lua as text. Whitespace and line breaks may change.

## 1.1.0 - 2026-12-20

- Add Laravel Boost guidelines and a standalone agent skill for generating Lua from PHP.
- Document installation with Composer and skill discovery with or without Boost.
- No migration is required. Boost is optional.

## 1.0.0 - 2026-10-13

- Framework-independent PHP API for Lua values, expressions, calls, and blocks.
- Fluent script builders, callback bodies, immutable expressions, and byte-preserving strings.
- Functions, branches, loops, lexical scopes, and control-flow validation.
- PHPUnit unit and interpreter tests, strict coverage and mutation gates.
- Explicit Unicode, Windows-1251, Japanese encoding, and binary string round-trip tests.
- Executable rule-generation example with date bounds, filters, callbacks, and ordered actions.
- PHPStan, Pint, Rector, dependency updates, and GitHub Actions.
