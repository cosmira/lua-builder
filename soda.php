<?php

declare(strict_types=1);

use Cosmira\Soda\Config\RuleCatalog;
use Cosmira\Soda\Config\Soda;
use Cosmira\Soda\Rules\Documentation\MultilineConstantPhpDoc;
use Cosmira\Soda\Rules\Documentation\MultilineMethodPhpDoc;
use Cosmira\Soda\Rules\Documentation\MultilinePropertyPhpDoc;
use Cosmira\Soda\Rules\Structure\MaxPublicMethods;
use Cosmira\Soda\Rules\Structure\NoTrivialFactories;

$rules = RuleCatalog::standard();

foreach ($rules as $index => $rule) {
    if ($rule instanceof MaxPublicMethods) {
        $rule->exclude([__DIR__.'/src/Expression.php']);
    }

    if ($rule instanceof NoTrivialFactories) {
        $rules[$index] = new NoTrivialFactories(['Cosmira\Lua\Lua::script']);
    }
}

return Soda::configure()
    ->withPaths(['src/'])
    ->with([
        ...$rules,
        new MultilineMethodPhpDoc(['public', 'protected', 'private']),
        new MultilinePropertyPhpDoc(['public', 'protected', 'private']),
        new MultilineConstantPhpDoc(['public', 'protected', 'private']),
    ]);
