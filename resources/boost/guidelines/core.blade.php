# Lua Builder

- Activate the `lua-builder` skill when generating Lua scripts or configuration from PHP with `cosmira/lua-builder`.
- Start with `Cosmira\Lua\Lua::script()`. Use `->toLua()` to get source text.
- Pass PHP data directly. Use `Lua::var('name')` to read a Lua variable. Never interpolate user input into Lua source.
- Assume Composer autoloading in application code. Do not require individual package files.
