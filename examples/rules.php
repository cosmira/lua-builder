<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Cosmira\Lua\Lua;
use Cosmira\Lua\Script;

$rules = [
    [
        'id'      => 'reports/日本語',
        'enabled' => true,
        'from'    => '2026-01-01',
        'until'   => '2026-12-31',
        'filters' => [
            ['attribute' => 'department', 'values' => ['Разработка', '開発']],
            ['attribute' => 'extension', 'values' => ['pdf', 'csv']],
        ],
        'actions' => [
            ['name' => 'tag', 'arguments' => ['Отчёты 📄']],
            ['name' => 'notify', 'arguments' => ['ops@example.test', '確認してください']],
        ],
    ],
    [
        'id'      => 'audit',
        'enabled' => true,
        'from'    => null,
        'until'   => null,
        'filters' => [],
        'actions' => [['name' => 'tag', 'arguments' => ['checked']]],
    ],
    [
        'id'      => 'paused',
        'enabled' => false,
        'from'    => null,
        'until'   => null,
        'filters' => [],
        'actions' => [['name' => 'tag', 'arguments' => ['paused']]],
    ],
];

$rules = array_filter($rules, fn (array $rule) => $rule['enabled']);
$handlers = Lua::var('handlers');
$script = Lua::script()
    ->local('handlers', [])
    ->function('get_config', [], fn (Script $lua) => $lua->return([
        'enabled'    => true,
        'recipients' => ['ops@example.test'],
    ]));

foreach ($rules as $rule) {
    $handler = Lua::function(['engine'], function (Script $lua) use ($rule): void {
        $checks = [];
        foreach ($rule['filters'] as $filter) {
            $filter['values'] = array_map(Lua::text(...), $filter['values']);
            $checks[] = Lua::call('engine.matches', $filter);
        }

        if ($checks) {
            $lua->if(Lua::all(...$checks)->not(), fn (Script $lua) => $lua->return(false));
        }

        foreach ($rule['actions'] as $action) {
            $lua->call('engine.'.$action['name'], ...array_map(Lua::text(...), $action['arguments']));
        }

        $lua->return(true);
    });

    $script->set($handlers->index(Lua::text($rule['id'])), $handler);
}

$script->function('process_rules', ['context', 'engine'], function (Script $lua) use ($rules, $handlers): void {
    $date = Lua::var('context.date');
    $engine = Lua::var('engine');

    foreach ($rules as $rule) {
        $bounds = [];
        if ($rule['from'] !== null) {
            $bounds[] = $date->greaterThanOrEqual($rule['from']);
        }
        if ($rule['until'] !== null) {
            $bounds[] = $date->lessThanOrEqual($rule['until']);
        }

        $handler = $handlers->index(Lua::text($rule['id']));

        if ($bounds) {
            $lua->if(Lua::all(...$bounds), fn (Script $lua) => $lua->call($handler, $engine));
        } else {
            $lua->call($handler, $engine);
        }
    }
});

echo $script;
