<?php

declare(strict_types=1);

namespace App\Domain\Workbench\Code;

/**
 * Lumora Code on the server (Sprint 19A, S19-1). A line-for-line port of
 * packages/core/src/code.ts so a program is marked exactly as it ran in the
 * browser or app; both pass packages/core/src/code.fixtures.json.
 *
 * Safe by construction: no file, network or PHP access, a 10 000-step limit,
 * 200 nested calls, 1 000 output lines and 1 000 items per list.
 */
final class LumoraCode
{
    public const STEP_LIMIT = 10000;

    private const KEYWORDS = ['let', 'if', 'else', 'while', 'repeat', 'function', 'return', 'true', 'false', 'and', 'or', 'not'];

    private const OPS = ['+=', '-=', '==', '!=', '<=', '>=', '&&', '||', '+', '-', '*', '/', '%', '<', '>', '=', '!', '(', ')', '{', '}', '[', ']', ',', ';'];

    private const DIRS = ['N', 'E', 'S', 'W'];

    private const STEP = ['N' => [0, -1], 'E' => [1, 0], 'S' => [0, 1], 'W' => [-1, 0]];

    /** @var list<array{t: string, v: string, line: int}> */
    private array $toks = [];

    private int $p = 0;

    /** @var array<string, mixed> */
    private array $run = [];

    /** @var array<string, array<string, mixed>>|null */
    private ?array $world = null;

    /** @var array<string, true> */
    private array $walls = [];

    /** @var array<string, array<string, mixed>> */
    private array $functions = [];

    private int $depth = 0;

    /**
     * Runs a program (in one robot world, or without a robot).
     *
     * @param  array<string, mixed>|null  $world
     * @return array<string, mixed> output, robot, painted, error, steps, lines, uses (as code.ts CodeRun)
     */
    public function run(string $src, ?array $world = null): array
    {
        $this->world = $world;
        $this->walls = [];
        foreach ((array) ($world['walls'] ?? []) as $w) {
            $this->walls[((int) $w[0]).','.((int) $w[1])] = true;
        }
        $this->functions = [];
        $this->depth = 0;
        $start = $world['start'] ?? null;
        $this->run = ['output' => [], 'robot' => is_array($start) ? ['x' => (int) $start['x'], 'y' => (int) $start['y'], 'dir' => (string) $start['dir'], 'path' => [[(int) $start['x'], (int) $start['y']]]] : null,
            'painted' => [], 'error' => null, 'steps' => 0, 'lines' => self::codeLines($src), 'uses' => ['loop' => false, 'if' => false, 'function' => false, 'variable' => false]];
        try {
            $program = $this->parse($src);
            foreach ($program as $n) {
                if ($n['k'] === 'function') {
                    $this->functions[$n['name']] = $n;
                    $this->run['uses']['function'] = true;
                }
            }
            $global = new CodeScope;
            $this->exec($program, [$global]);
        } catch (CodeError $e) {
            $this->run['error'] = ['message' => $e->getMessage(), 'line' => $e->codeLine];
        } catch (CodeReturn) {
            // a return at the top level just stops
        } catch (\Throwable) {
            $this->run['error'] = ['message' => 'Something went wrong.', 'line' => 0];
        }

        return $this->run;
    }

    public static function codeLines(string $src): int
    {
        $n = 0;
        foreach (explode("\n", $src) as $l) {
            $l = trim((string) preg_replace('#//.*$#', '', $l));
            if ($l !== '' && $l !== '{' && $l !== '}' && $l !== '};') {
                $n++;
            }
        }

        return $n;
    }

    /** @return list<array{t: string, v: string, line: int}> */
    public function tokenize(string $src): array
    {
        $chars = mb_str_split($src);
        $len = count($chars);
        $out = [];
        $i = 0;
        $line = 1;
        while ($i < $len) {
            $c = $chars[$i];
            if ($c === "\n") {
                $line++;
                $i++;

                continue;
            }
            if ($c === ' ' || $c === "\t" || $c === "\r") {
                $i++;

                continue;
            }
            if ($c === '/' && ($chars[$i + 1] ?? '') === '/') {
                while ($i < $len && $chars[$i] !== "\n") {
                    $i++;
                }

                continue;
            }
            if (preg_match('/[0-9]/', $c) === 1) {
                $j = $i;
                while ($j < $len && preg_match('/[0-9.]/', $chars[$j]) === 1) {
                    $j++;
                }
                $v = implode('', array_slice($chars, $i, $j - $i));
                if (substr_count($v, '.') > 1) {
                    throw new CodeError('That number has too many dots.', $line);
                }
                $out[] = ['t' => 'num', 'v' => $v, 'line' => $line];
                $i = $j;

                continue;
            }
            if ($c === '"' || $c === "'") {
                $j = $i + 1;
                $s = '';
                while ($j < $len && $chars[$j] !== $c) {
                    if ($chars[$j] === "\n") {
                        throw new CodeError('Text needs a closing quote on the same line.', $line);
                    }
                    $s .= $chars[$j];
                    $j++;
                }
                if ($j >= $len) {
                    throw new CodeError('Text needs a closing quote.', $line);
                }
                $out[] = ['t' => 'str', 'v' => $s, 'line' => $line];
                $i = $j + 1;

                continue;
            }
            if (preg_match('/[A-Za-z_]/', $c) === 1) {
                $j = $i;
                while ($j < $len && preg_match('/[A-Za-z0-9_]/', $chars[$j]) === 1) {
                    $j++;
                }
                $w = implode('', array_slice($chars, $i, $j - $i));
                $out[] = ['t' => in_array($w, self::KEYWORDS, true) ? 'kw' : 'id', 'v' => $w, 'line' => $line];
                $i = $j;

                continue;
            }
            $op = null;
            foreach (self::OPS as $o) {
                if (implode('', array_slice($chars, $i, mb_strlen($o))) === $o) {
                    $op = $o;
                    break;
                }
            }
            if ($op === null) {
                throw new CodeError("I don’t understand “{$c}”.", $line);
            }
            $out[] = ['t' => 'op', 'v' => $op, 'line' => $line];
            $i += mb_strlen($op);
        }
        $out[] = ['t' => 'eof', 'v' => '', 'line' => $line];

        return $out;
    }

    // ---- parser (mirrors code.ts) ----

    /** @return list<array<string, mixed>> */
    private function parse(string $src): array
    {
        $this->toks = $this->tokenize($src);
        $this->p = 0;
        $program = [];
        while ($this->peek()['t'] !== 'eof') {
            $program[] = $this->statement();
        }

        return $program;
    }

    /** @return array{t: string, v: string, line: int} */
    private function peek(): array
    {
        return $this->toks[$this->p];
    }

    /** @return array{t: string, v: string, line: int} */
    private function next(): array
    {
        return $this->toks[$this->p++];
    }

    private function is(string $v): bool
    {
        $t = $this->peek();

        return ($t['t'] === 'op' || $t['t'] === 'kw') && $t['v'] === $v;
    }

    private function expect(string $v): void
    {
        if (! $this->is($v)) {
            $t = $this->peek();
            throw new CodeError($t['t'] === 'eof' ? "Expected “{$v}” before the end." : "Expected “{$v}” but found “{$t['v']}”.", $t['line']);
        }
        $this->next();
    }

    /** Between items of a list or call: a comma unless the list closes here. */
    private function separator(string $close): void
    {
        if (! $this->is($close)) {
            $this->expect(',');
        }
    }

    /** @return list<array<string, mixed>> */
    private function block(): array
    {
        $this->expect('{');
        $body = [];
        while (! $this->is('}')) {
            if ($this->peek()['t'] === 'eof') {
                throw new CodeError('A “{” is missing its “}”.', $this->peek()['line']);
            }
            $body[] = $this->statement();
        }
        $this->expect('}');

        return $body;
    }

    /** @return array<string, mixed> */
    private function statement(): array
    {
        $tok = $this->peek();
        if ($this->is('let')) {
            $this->next();
            $name = $this->next();
            if ($name['t'] !== 'id') {
                throw new CodeError('“let” needs a name, like let count = 0', $tok['line']);
            }
            $this->expect('=');
            $node = ['k' => 'let', 'name' => $name['v'], 'value' => $this->expr(), 'line' => $tok['line']];
        } elseif ($this->is('if')) {
            $this->next();
            $this->expect('(');
            $test = $this->expr();
            $this->expect(')');
            $then = $this->block();
            $other = null;
            if ($this->is('else')) {
                $this->next();
                $other = $this->is('if') ? [$this->statement()] : $this->block();
            }

            return ['k' => 'if', 'test' => $test, 'then' => $then, 'other' => $other, 'line' => $tok['line']];
        } elseif ($this->is('while') || $this->is('repeat')) {
            $kind = $this->next()['v'];
            $this->expect('(');
            $test = $this->expr();
            $this->expect(')');

            return ['k' => $kind, 'test' => $test, 'body' => $this->block(), 'line' => $tok['line']];
        } elseif ($this->is('function')) {
            $this->next();
            $name = $this->next();
            if ($name['t'] !== 'id') {
                throw new CodeError('A function needs a name.', $tok['line']);
            }
            $this->expect('(');
            $params = [];
            while (! $this->is(')')) {
                $pn = $this->next();
                if ($pn['t'] !== 'id') {
                    throw new CodeError('Function inputs must be names.', $tok['line']);
                }
                $params[] = $pn['v'];
                $this->separator(')');
            }
            $this->expect(')');

            return ['k' => 'function', 'name' => $name['v'], 'params' => $params, 'body' => $this->block(), 'line' => $tok['line']];
        } elseif ($this->is('return')) {
            $this->next();
            $value = $this->is('}') || $this->is(';') ? null : $this->expr();
            $node = ['k' => 'return', 'value' => $value, 'line' => $tok['line']];
        } elseif ($tok['t'] === 'id' && isset($this->toks[$this->p + 1]) && $this->toks[$this->p + 1]['t'] === 'op' && in_array($this->toks[$this->p + 1]['v'], ['=', '+=', '-='], true)) {
            $this->next();
            $op = $this->next()['v'];
            $node = ['k' => 'set', 'name' => $tok['v'], 'op' => $op, 'value' => $this->expr(), 'line' => $tok['line']];
        } else {
            $node = ['k' => 'expr', 'value' => $this->expr(), 'line' => $tok['line']];
        }
        if ($this->is(';')) {
            $this->next();
        }

        return $node;
    }

    /**
     * @param  list<string>  $ops
     * @return array<string, mixed>
     */
    private function binary(callable $sub, array $ops): array
    {
        $left = $sub();
        while (in_array($this->peek()['t'], ['op', 'kw'], true) && in_array($this->peek()['v'], $ops, true)) {
            $op = $this->next();
            $left = ['k' => 'bin', 'op' => $op['v'] === '&&' ? 'and' : ($op['v'] === '||' ? 'or' : $op['v']), 'left' => $left, 'right' => $sub(), 'line' => $op['line']];
        }

        return $left;
    }

    /** @return array<string, mixed> */
    private function expr(): array
    {
        return $this->binary(fn (): array => $this->andExpr(), ['or', '||']);
    }

    /** @return array<string, mixed> */
    private function andExpr(): array
    {
        return $this->binary(fn (): array => $this->cmp(), ['and', '&&']);
    }

    /** @return array<string, mixed> */
    private function cmp(): array
    {
        return $this->binary(fn (): array => $this->add(), ['==', '!=', '<', '<=', '>', '>=']);
    }

    /** @return array<string, mixed> */
    private function add(): array
    {
        return $this->binary(fn (): array => $this->mul(), ['+', '-']);
    }

    /** @return array<string, mixed> */
    private function mul(): array
    {
        return $this->binary(fn (): array => $this->unary(), ['*', '/', '%']);
    }

    /** @return array<string, mixed> */
    private function unary(): array
    {
        if ($this->is('-') || $this->is('!') || $this->is('not')) {
            $tok = $this->next();

            return ['k' => 'un', 'op' => $tok['v'] === '-' ? '-' : 'not', 'value' => $this->unary(), 'line' => $tok['line']];
        }

        return $this->postfix();
    }

    /** @return array<string, mixed> */
    private function postfix(): array
    {
        $e = $this->primary();
        while ($this->is('[')) {
            $tok = $this->next();
            $index = $this->expr();
            $this->expect(']');
            $e = ['k' => 'index', 'target' => $e, 'index' => $index, 'line' => $tok['line']];
        }

        return $e;
    }

    /** @return array<string, mixed> */
    private function primary(): array
    {
        $tok = $this->next();
        if ($tok['t'] === 'num') {
            $n = (float) $tok['v'];

            return ['k' => 'lit', 'value' => floor($n) === $n && abs($n) < 1e15 ? (int) $n : $n, 'line' => $tok['line']];
        }
        if ($tok['t'] === 'str') {
            return ['k' => 'lit', 'value' => $tok['v'], 'line' => $tok['line']];
        }
        if ($tok['t'] === 'kw' && ($tok['v'] === 'true' || $tok['v'] === 'false')) {
            return ['k' => 'lit', 'value' => $tok['v'] === 'true', 'line' => $tok['line']];
        }
        if ($tok['t'] === 'op' && $tok['v'] === '(') {
            $e = $this->expr();
            $this->expect(')');

            return $e;
        }
        if ($tok['t'] === 'op' && $tok['v'] === '[') {
            $items = [];
            while (! $this->is(']')) {
                $items[] = $this->expr();
                $this->separator(']');
            }
            $this->expect(']');

            return ['k' => 'list', 'items' => $items, 'line' => $tok['line']];
        }
        if ($tok['t'] === 'id') {
            if ($this->is('(')) {
                $this->next();
                $args = [];
                while (! $this->is(')')) {
                    $args[] = $this->expr();
                    $this->separator(')');
                }
                $this->expect(')');

                return ['k' => 'call', 'name' => $tok['v'], 'args' => $args, 'line' => $tok['line']];
            }

            return ['k' => 'var', 'name' => $tok['v'], 'line' => $tok['line']];
        }
        throw new CodeError($tok['t'] === 'eof' ? 'The program ends too soon.' : "I didn’t expect “{$tok['v']}” here.", $tok['line']);
    }

    // ---- interpreter (mirrors code.ts) ----

    public static function show(mixed $v): string
    {
        if ($v === null) {
            return 'nothing';
        }
        if ($v instanceof CodeList) {
            return '['.implode(', ', array_map(fn ($x): string => self::show($x), $v->items)).']';
        }
        if (is_bool($v)) {
            return $v ? 'true' : 'false';
        }
        if (is_int($v) || is_float($v)) {
            $r = round((float) $v, 6);
            if (floor($r) === $r && abs($r) < 1e15) {
                return (string) (int) $r;
            }

            return rtrim(rtrim(sprintf('%.6F', $r), '0'), '.');
        }

        return (string) $v;
    }

    private static function kind(mixed $v): string
    {
        return match (true) {
            $v === null => 'null', is_bool($v) => 'bool', is_int($v) || is_float($v) => 'number', $v instanceof CodeList => 'list', default => 'string',
        };
    }

    private static function truthy(mixed $v): bool
    {
        return ! ($v === false || $v === null || $v === 0 || $v === 0.0 || $v === '');
    }

    private function step(int $line): void
    {
        if (++$this->run['steps'] > self::STEP_LIMIT) {
            throw new CodeError('Your program ran too long. Does a loop need a way to stop?', $line);
        }
    }

    private function num(mixed $v, int $line): int|float
    {
        if (! is_int($v) && ! is_float($v)) {
            throw new CodeError('Expected a number but got '.self::show($v).'.', $line);
        }

        return $v;
    }

    /** @return array{0: int, 1: int} */
    private function ahead(): array
    {
        $r = $this->run['robot'];

        return [$r['x'] + self::STEP[$r['dir']][0], $r['y'] + self::STEP[$r['dir']][1]];
    }

    private function blocked(int $x, int $y): bool
    {
        return $this->world === null || $x < 0 || $y < 0 || $x >= (int) $this->world['width'] || $y >= (int) $this->world['height'] || isset($this->walls["{$x},{$y}"]);
    }

    private function needRobot(int $line): void
    {
        if ($this->run['robot'] === null || $this->world === null) {
            throw new CodeError('There is no robot in this challenge.', $line);
        }
    }

    /**
     * @param  list<mixed>  $args
     * @param  list<CodeScope>  $scope
     */
    private function call(string $name, array $args, int $line, array $scope): mixed
    {
        switch ($name) {
            case 'say':
                if (count($this->run['output']) < 1000) {
                    $this->run['output'][] = implode(' ', array_map(fn ($a): string => self::show($a), $args));
                }

                return null;
            case 'length':
                $v = $args[0] ?? null;
                if ($v instanceof CodeList) {
                    return count($v->items);
                }
                if (is_string($v)) {
                    return mb_strlen($v);
                }
                throw new CodeError('length() needs a list or text.', $line);
            case 'push':
                $l = $args[0] ?? null;
                if (! $l instanceof CodeList) {
                    throw new CodeError('push() needs a list first.', $line);
                }
                if (count($l->items) >= 1000) {
                    throw new CodeError('That list is too long.', $line);
                }
                $l->items[] = $args[1] ?? null;

                return count($l->items);
            case 'move':
                $this->needRobot($line);
                [$x, $y] = $this->ahead();
                if ($this->blocked($x, $y)) {
                    throw new CodeError('The robot bumped into a wall.', $line);
                }
                $this->run['robot']['x'] = $x;
                $this->run['robot']['y'] = $y;
                $this->run['robot']['path'][] = [$x, $y];

                return null;
            case 'turn_left':
                $this->needRobot($line);
                $this->run['robot']['dir'] = self::DIRS[(array_search($this->run['robot']['dir'], self::DIRS, true) + 3) % 4];

                return null;
            case 'turn_right':
                $this->needRobot($line);
                $this->run['robot']['dir'] = self::DIRS[(array_search($this->run['robot']['dir'], self::DIRS, true) + 1) % 4];

                return null;
            case 'paint':
                $this->needRobot($line);
                $this->run['painted'][$this->run['robot']['x'].','.$this->run['robot']['y']] = is_string($args[0] ?? null) ? $args[0] : 'yellow';

                return null;
            case 'wall_ahead':
                $this->needRobot($line);
                [$x, $y] = $this->ahead();

                return $this->blocked($x, $y);
            case 'at_goal':
                $this->needRobot($line);
                $g = $this->world['goal'] ?? null;

                return is_array($g) && $this->run['robot']['x'] === (int) $g['x'] && $this->run['robot']['y'] === (int) $g['y'];
        }
        $fn = $this->functions[$name] ?? throw new CodeError("There is no command called {$name}().", $line);
        if (++$this->depth > 200) {
            throw new CodeError('Too many functions calling each other.', $line);
        }
        $local = new CodeScope;
        foreach ($fn['params'] as $i => $p) {
            $local->vars[$p] = $args[$i] ?? null;
        }
        try {
            $this->exec($fn['body'], [$scope[0], $local]);
        } catch (CodeReturn $r) {
            return $r->value;
        } finally {
            $this->depth--;
        }

        return null;
    }

    /** @param list<CodeScope> $scope */
    private function lookup(array $scope, string $name): ?CodeScope
    {
        for ($i = count($scope) - 1; $i >= 0; $i--) {
            if (array_key_exists($name, $scope[$i]->vars)) {
                return $scope[$i];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $n
     * @param  list<CodeScope>  $scope
     */
    private function evaluate(array $n, array $scope): mixed
    {
        $line = (int) $n['line'];
        $this->step($line);
        switch ($n['k']) {
            case 'lit':
                return $n['value'];
            case 'list':
                return new CodeList(array_map(fn (array $i): mixed => $this->evaluate($i, $scope), $n['items']));
            case 'var':
                $s = $this->lookup($scope, $n['name']) ?? throw new CodeError("{$n['name']} has no value yet. Use let {$n['name']} = … first.", $line);

                return $s->vars[$n['name']];
            case 'index':
                $t = $this->evaluate($n['target'], $scope);
                $i = $this->num($this->evaluate($n['index'], $scope), $line);
                if (! $t instanceof CodeList && ! is_string($t)) {
                    throw new CodeError('Only lists and text have positions.', $line);
                }
                $len = $t instanceof CodeList ? count($t->items) : mb_strlen($t);
                if (floor((float) $i) !== (float) $i || $i < 0 || $i >= $len) {
                    throw new CodeError('Position '.self::show($i)." is outside the list (it has {$len}).", $line);
                }

                return $t instanceof CodeList ? $t->items[(int) $i] : mb_substr($t, (int) $i, 1);
            case 'un':
                $v = $this->evaluate($n['value'], $scope);

                return $n['op'] === '-' ? -$this->num($v, $line) : ! self::truthy($v);
            case 'bin':
                $op = $n['op'];
                if ($op === 'and') {
                    return self::truthy($this->evaluate($n['left'], $scope)) ? self::truthy($this->evaluate($n['right'], $scope)) : false;
                }
                if ($op === 'or') {
                    return self::truthy($this->evaluate($n['left'], $scope)) ? true : self::truthy($this->evaluate($n['right'], $scope));
                }
                $a = $this->evaluate($n['left'], $scope);
                $b = $this->evaluate($n['right'], $scope);
                switch ($op) {
                    case '+': return is_string($a) || is_string($b) ? self::show($a).self::show($b) : $this->num($a, $line) + $this->num($b, $line);
                    case '-': return $this->num($a, $line) - $this->num($b, $line);
                    case '*': return $this->num($a, $line) * $this->num($b, $line);
                    case '/':
                        $d = $this->num($b, $line);
                        if ($d == 0) {
                            throw new CodeError('You can’t divide by 0.', $line);
                        }
                        $q = $this->num($a, $line) / $d;

                        return is_float($q) && floor($q) === $q && abs($q) < 1e15 ? (int) $q : $q;
                    case '%':
                        $d = $this->num($b, $line);
                        if ($d == 0) {
                            throw new CodeError('You can’t divide by 0.', $line);
                        }
                        $m = fmod((float) $this->num($a, $line), (float) $d);

                        return floor($m) === $m && abs($m) < 1e15 ? (int) $m : $m;
                    case '==': return self::show($a) === self::show($b) && self::kind($a) === self::kind($b);
                    case '!=': return ! (self::show($a) === self::show($b) && self::kind($a) === self::kind($b));
                    case '<': return $this->num($a, $line) < $this->num($b, $line);
                    case '<=': return $this->num($a, $line) <= $this->num($b, $line);
                    case '>': return $this->num($a, $line) > $this->num($b, $line);
                    case '>=': return $this->num($a, $line) >= $this->num($b, $line);
                }
                throw new CodeError("Unknown sign {$op}.", $line);
            case 'call':
                $args = array_map(fn (array $a): mixed => $this->evaluate($a, $scope), $n['args']);

                return $this->call($n['name'], $args, $line, $scope);
        }
        throw new CodeError('Something went wrong.', $line);
    }

    /**
     * @param  list<array<string, mixed>>  $body
     * @param  list<CodeScope>  $scope
     */
    private function exec(array $body, array $scope): void
    {
        foreach ($body as $n) {
            $line = (int) $n['line'];
            $this->step($line);
            $top = $scope[count($scope) - 1];
            switch ($n['k']) {
                case 'let':
                    $this->run['uses']['variable'] = true;
                    $top->vars[$n['name']] = $this->evaluate($n['value'], $scope);
                    break;
                case 'set':
                    $s = $this->lookup($scope, $n['name']) ?? throw new CodeError("{$n['name']} has no value yet. Use let {$n['name']} = … first.", $line);
                    $v = $this->evaluate($n['value'], $scope);
                    $old = $s->vars[$n['name']];
                    $s->vars[$n['name']] = match ($n['op']) {
                        '=' => $v,
                        '+=' => is_string($old) || is_string($v) ? self::show($old).self::show($v) : $this->num($old, $line) + $this->num($v, $line),
                        default => $this->num($old, $line) - $this->num($v, $line),
                    };
                    $this->run['uses']['variable'] = true;
                    break;
                case 'if':
                    $this->run['uses']['if'] = true;
                    $this->exec(self::truthy($this->evaluate($n['test'], $scope)) ? $n['then'] : ($n['other'] ?? []), $scope);
                    break;
                case 'while':
                    $this->run['uses']['loop'] = true;
                    while (self::truthy($this->evaluate($n['test'], $scope))) {
                        $this->exec($n['body'], $scope);
                    }
                    break;
                case 'repeat':
                    $this->run['uses']['loop'] = true;
                    $times = $this->num($this->evaluate($n['test'], $scope), $line);
                    if (floor((float) $times) !== (float) $times || $times < 0) {
                        throw new CodeError('repeat needs a whole number, like repeat (4).', $line);
                    }
                    for ($i = 0; $i < $times; $i++) {
                        $this->exec($n['body'], $scope);
                    }
                    break;
                case 'function':
                    $this->run['uses']['function'] = true;
                    $this->functions[$n['name']] = $n;
                    break;
                case 'return':
                    throw new CodeReturn($n['value'] !== null ? $this->evaluate($n['value'], $scope) : null);
                default:
                    $this->evaluate($n['value'], $scope);
            }
        }
    }
}
