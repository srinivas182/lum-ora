/**
 * Lumora Code (Sprint 19A, S19-1): a small, safe teaching language close to
 * JavaScript. Runs instantly in the browser and the app; the API runs the
 * same rules again (app/Domain/Workbench/Code/LumoraCode.php) to mark a
 * challenge. Both pass the same fixtures (code.fixtures.json).
 *
 * Statements: let x = …; x = …; x += …; if (…) {…} else {…}; while (…) {…};
 * repeat (n) {…}; function f(a, b) {…}; return …; and expressions.
 * Values: numbers, text ("…"), true/false, lists ([1, 2]).
 * Built-ins: say(…), length(x), push(list, x), and for robot challenges
 * move(), turn_left(), turn_right(), paint(colour?), wall_ahead(), at_goal().
 * Limits: 10 000 steps, 200 nested calls, 1 000 output lines.
 */

export type CodeValue = number | string | boolean | null | CodeValue[];
export type Dir = 'N' | 'E' | 'S' | 'W';
export interface RobotWorld { width: number; height: number; walls?: [number, number][]; start: { x: number; y: number; dir: Dir }; goal?: { x: number; y: number } }
export interface CodeScene { kind: 'robot' | 'output'; worlds?: RobotWorld[] }
export interface CodeRun {
  output: string[];
  robot: { x: number; y: number; dir: Dir; path: [number, number][] } | null;
  painted: Record<string, string>;
  error: { message: string; line: number } | null;
  steps: number;
  lines: number;
  uses: { loop: boolean; if: boolean; function: boolean; variable: boolean };
}
export interface CodeCheck { key: string; passed: boolean; message: string }
export interface CodeResult { passed: boolean; checks: CodeCheck[]; runs: CodeRun[]; stats: { lines: number; steps: number } }
export type CodeTest =
  | { key: 'goal' }
  | { key: 'painted'; cells: [number, number][] }
  | { key: 'output'; lines: string[] }
  | { key: 'uses'; what: 'loop' | 'if' | 'function' | 'variable' }
  | { key: 'max_lines'; lines: number };

export const CODE_STEP_LIMIT = 10000;

type Tok = { t: 'num' | 'str' | 'id' | 'kw' | 'op' | 'eof'; v: string; line: number };
const KEYWORDS = new Set(['let', 'if', 'else', 'while', 'repeat', 'function', 'return', 'true', 'false', 'and', 'or', 'not']);
const OPS = ['+=', '-=', '==', '!=', '<=', '>=', '&&', '||', '+', '-', '*', '/', '%', '<', '>', '=', '!', '(', ')', '{', '}', '[', ']', ',', ';'];

class CodeError extends Error {
  constructor(message: string, public line: number) { super(message); }
}

export function tokenize(src: string): Tok[] {
  const out: Tok[] = [];
  let i = 0;
  let line = 1;
  while (i < src.length) {
    const c = src.charAt(i);
    if (c === '\n') { line++; i++; continue; }
    if (c === ' ' || c === '\t' || c === '\r') { i++; continue; }
    if (c === '/' && src.charAt(i + 1) === '/') { while (i < src.length && src.charAt(i) !== '\n') i++; continue; }
    if (/[0-9]/.test(c)) {
      let j = i;
      while (j < src.length && /[0-9.]/.test(src.charAt(j))) j++;
      if (src.slice(i, j).split('.').length > 2) throw new CodeError('That number has too many dots.', line);
      out.push({ t: 'num', v: src.slice(i, j), line });
      i = j;
      continue;
    }
    if (c === '"' || c === "'") {
      let j = i + 1;
      let s = '';
      while (j < src.length && src.charAt(j) !== c) {
        if (src.charAt(j) === '\n') throw new CodeError('Text needs a closing quote on the same line.', line);
        s += src.charAt(j);
        j++;
      }
      if (j >= src.length) throw new CodeError('Text needs a closing quote.', line);
      out.push({ t: 'str', v: s, line });
      i = j + 1;
      continue;
    }
    if (/[A-Za-z_]/.test(c)) {
      let j = i;
      while (j < src.length && /[A-Za-z0-9_]/.test(src.charAt(j))) j++;
      const w = src.slice(i, j);
      out.push({ t: KEYWORDS.has(w) ? 'kw' : 'id', v: w, line });
      i = j;
      continue;
    }
    const op = OPS.find((o) => src.startsWith(o, i));
    if (!op) throw new CodeError(`I don’t understand “${c}”.`, line);
    out.push({ t: 'op', v: op, line });
    i += op.length;
  }
  out.push({ t: 'eof', v: '', line });
  return out;
}

// AST: plain objects so the PHP port can mirror them exactly.
type Node = Record<string, unknown> & { k: string; line: number };

export function parse(src: string): Node[] {
  const toks = tokenize(src);
  let p = 0;
  const peek = (): Tok => toks[p] as Tok;
  const next = (): Tok => toks[p++] as Tok;
  const is = (v: string) => (peek().t === 'op' || peek().t === 'kw') && peek().v === v;
  const expect = (v: string) => {
    if (!is(v)) throw new CodeError(peek().t === 'eof' ? `Expected “${v}” before the end.` : `Expected “${v}” but found “${peek().v}”.`, peek().line);
    return next();
  };
  const block = (): Node[] => {
    expect('{');
    const body: Node[] = [];
    while (!is('}')) {
      if (peek().t === 'eof') throw new CodeError('A “{” is missing its “}”.', peek().line);
      body.push(statement());
    }
    expect('}');
    return body;
  };
  const statement = (): Node => {
    const tok = peek();
    let node: Node;
    if (is('let')) {
      next();
      const name = next();
      if (name.t !== 'id') throw new CodeError('“let” needs a name, like let count = 0', tok.line);
      expect('=');
      node = { k: 'let', name: name.v, value: expr(), line: tok.line };
    } else if (is('if')) {
      next();
      expect('(');
      const test = expr();
      expect(')');
      const then = block();
      let other: Node[] | null = null;
      if (is('else')) {
        next();
        other = is('if') ? [statement()] : block();
      }
      return { k: 'if', test, then, other, line: tok.line };
    } else if (is('while') || is('repeat')) {
      const kind = next().v;
      expect('(');
      const test = expr();
      expect(')');
      return { k: kind, test, body: block(), line: tok.line };
    } else if (is('function')) {
      next();
      const name = next();
      if (name.t !== 'id') throw new CodeError('A function needs a name.', tok.line);
      expect('(');
      const params: string[] = [];
      while (!is(')')) {
        const pn = next();
        if (pn.t !== 'id') throw new CodeError('Function inputs must be names.', tok.line);
        params.push(pn.v);
        if (!is(')')) expect(',');
      }
      expect(')');
      return { k: 'function', name: name.v, params, body: block(), line: tok.line };
    } else if (is('return')) {
      next();
      const value = is('}') || is(';') ? null : expr();
      node = { k: 'return', value, line: tok.line };
    } else if (tok.t === 'id' && toks[p + 1]?.t === 'op' && ['=', '+=', '-='].includes(toks[p + 1]?.v ?? '')) {
      next();
      const op = next().v;
      node = { k: 'set', name: tok.v, op, value: expr(), line: tok.line };
    } else {
      node = { k: 'expr', value: expr(), line: tok.line };
    }
    if (is(';')) next();
    return node;
  };
  const binary = (sub: () => Node, ops: string[]) => (): Node => {
    let left = sub();
    while ((peek().t === 'op' || peek().t === 'kw') && ops.includes(peek().v)) {
      const op = next();
      left = { k: 'bin', op: op.v === '&&' ? 'and' : op.v === '||' ? 'or' : op.v, left, right: sub(), line: op.line };
    }
    return left;
  };
  const primary = (): Node => {
    const tok = next();
    if (tok.t === 'num') return { k: 'lit', value: Number(tok.v), line: tok.line };
    if (tok.t === 'str') return { k: 'lit', value: tok.v, line: tok.line };
    if (tok.t === 'kw' && (tok.v === 'true' || tok.v === 'false')) return { k: 'lit', value: tok.v === 'true', line: tok.line };
    if (tok.t === 'op' && tok.v === '(') {
      const e = expr();
      expect(')');
      return e;
    }
    if (tok.t === 'op' && tok.v === '[') {
      const items: Node[] = [];
      while (!is(']')) {
        items.push(expr());
        if (!is(']')) expect(',');
      }
      expect(']');
      return { k: 'list', items, line: tok.line };
    }
    if (tok.t === 'id') {
      if (is('(')) {
        next();
        const args: Node[] = [];
        while (!is(')')) {
          args.push(expr());
          if (!is(')')) expect(',');
        }
        expect(')');
        return { k: 'call', name: tok.v, args, line: tok.line };
      }
      return { k: 'var', name: tok.v, line: tok.line };
    }
    throw new CodeError(tok.t === 'eof' ? 'The program ends too soon.' : `I didn’t expect “${tok.v}” here.`, tok.line);
  };
  const postfix = (): Node => {
    let e = primary();
    while (is('[')) {
      const tok = next();
      const index = expr();
      expect(']');
      e = { k: 'index', target: e, index, line: tok.line };
    }
    return e;
  };
  const unary = (): Node => {
    if (is('-') || is('!') || is('not')) {
      const tok = next();
      return { k: 'un', op: tok.v === '-' ? '-' : 'not', value: unary(), line: tok.line };
    }
    return postfix();
  };
  const mul = binary(unary, ['*', '/', '%']);
  const add = binary(mul, ['+', '-']);
  const cmp = binary(add, ['==', '!=', '<', '<=', '>', '>=']);
  const and = binary(cmp, ['and', '&&']);
  const expr: () => Node = binary(and, ['or', '||']);

  const program: Node[] = [];
  while (peek().t !== 'eof') program.push(statement());
  return program;
}

const DIRS: Dir[] = ['N', 'E', 'S', 'W'];
const STEP: Record<Dir, [number, number]> = { N: [0, -1], E: [1, 0], S: [0, 1], W: [-1, 0] };

/** Counts the lines that hold code (not blank, not only a comment or a brace). */
export function codeLines(src: string): number {
  return src.split('\n').map((l) => l.replace(/\/\/.*$/, '').trim()).filter((l) => l !== '' && l !== '{' && l !== '}' && l !== '};').length;
}

export function runCode(src: string, world?: RobotWorld): CodeRun {
  const run: CodeRun = { output: [], robot: world ? { x: world.start.x, y: world.start.y, dir: world.start.dir, path: [[world.start.x, world.start.y]] } : null, painted: {}, error: null, steps: 0, lines: codeLines(src), uses: { loop: false, if: false, function: false, variable: false } };
  const walls = new Set((world?.walls ?? []).map(([x, y]) => `${x},${y}`));
  const functions = new Map<string, Node>();
  let depth = 0;

  const show = (v: CodeValue): string => (v === null ? 'nothing' : Array.isArray(v) ? `[${v.map(show).join(', ')}]` : typeof v === 'number' ? String(Math.round(v * 1e6) / 1e6) : String(v));
  const truthy = (v: CodeValue) => !(v === false || v === null || v === 0 || v === '');
  const step = (line: number) => {
    if (++run.steps > CODE_STEP_LIMIT) throw new CodeError('Your program ran too long. Does a loop need a way to stop?', line);
  };
  const num = (v: CodeValue, line: number): number => {
    if (typeof v !== 'number') throw new CodeError(`Expected a number but got ${show(v)}.`, line);
    return v;
  };
  const needRobot = (line: number) => {
    if (!run.robot || !world) throw new CodeError('There is no robot in this challenge.', line);
    return run.robot;
  };
  const ahead = (r: NonNullable<CodeRun['robot']>): [number, number] => [r.x + STEP[r.dir][0], r.y + STEP[r.dir][1]];
  const blocked = (x: number, y: number) => !world || x < 0 || y < 0 || x >= world.width || y >= world.height || walls.has(`${x},${y}`);

  class Return { constructor(public value: CodeValue) {} }

  const call = (name: string, args: CodeValue[], line: number, scope: Map<string, CodeValue>[]): CodeValue => {
    switch (name) {
      case 'say': if (run.output.length < 1000) run.output.push(args.map(show).join(' ')); return null;
      case 'length': { const v = args[0]; if (Array.isArray(v) || typeof v === 'string') return v.length; throw new CodeError('length() needs a list or text.', line); }
      case 'push': { const l = args[0]; if (!Array.isArray(l)) throw new CodeError('push() needs a list first.', line); if (l.length >= 1000) throw new CodeError('That list is too long.', line); l.push(args[1] ?? null); return l.length; }
      case 'move': { const r = needRobot(line); const [x, y] = ahead(r); if (blocked(x, y)) throw new CodeError('The robot bumped into a wall.', line); r.x = x; r.y = y; r.path.push([x, y]); return null; }
      case 'turn_left': { const r = needRobot(line); r.dir = DIRS[(DIRS.indexOf(r.dir) + 3) % 4] as Dir; return null; }
      case 'turn_right': { const r = needRobot(line); r.dir = DIRS[(DIRS.indexOf(r.dir) + 1) % 4] as Dir; return null; }
      case 'paint': { const r = needRobot(line); run.painted[`${r.x},${r.y}`] = typeof args[0] === 'string' ? args[0] : 'yellow'; return null; }
      case 'wall_ahead': { const r = needRobot(line); const [x, y] = ahead(r); return blocked(x, y); }
      case 'at_goal': { const r = needRobot(line); return !!world?.goal && r.x === world.goal.x && r.y === world.goal.y; }
    }
    const fn = functions.get(name);
    if (!fn) throw new CodeError(`There is no command called ${name}().`, line);
    const params = fn.params as string[];
    if (++depth > 200) throw new CodeError('Too many functions calling each other.', line);
    const local = new Map<string, CodeValue>();
    params.forEach((p, i) => local.set(p, args[i] ?? null));
    try {
      exec(fn.body as Node[], [scope[0] as Map<string, CodeValue>, local]);
    } catch (e) {
      if (e instanceof Return) return e.value;
      throw e;
    } finally {
      depth--;
    }
    return null;
  };

  const lookup = (scope: Map<string, CodeValue>[], name: string) => [...scope].reverse().find((s) => s.has(name));

  const evaluate = (n: Node, scope: Map<string, CodeValue>[]): CodeValue => {
    step(n.line);
    switch (n.k) {
      case 'lit': return n.value as CodeValue;
      case 'list': return (n.items as Node[]).map((i) => evaluate(i, scope));
      case 'var': {
        const s = lookup(scope, n.name as string);
        if (!s) throw new CodeError(`${n.name as string} has no value yet. Use let ${n.name as string} = … first.`, n.line);
        return s.get(n.name as string) as CodeValue;
      }
      case 'index': {
        const t = evaluate(n.target as Node, scope);
        const i = num(evaluate(n.index as Node, scope), n.line);
        if (!Array.isArray(t) && typeof t !== 'string') throw new CodeError('Only lists and text have positions.', n.line);
        if (!Number.isInteger(i) || i < 0 || i >= t.length) throw new CodeError(`Position ${i} is outside the list (it has ${t.length}).`, n.line);
        return t[i] as CodeValue;
      }
      case 'un': {
        const v = evaluate(n.value as Node, scope);
        return n.op === '-' ? -num(v, n.line) : !truthy(v);
      }
      case 'bin': {
        const op = n.op as string;
        if (op === 'and') return truthy(evaluate(n.left as Node, scope)) ? truthy(evaluate(n.right as Node, scope)) : false;
        if (op === 'or') return truthy(evaluate(n.left as Node, scope)) ? true : truthy(evaluate(n.right as Node, scope));
        const a = evaluate(n.left as Node, scope);
        const b = evaluate(n.right as Node, scope);
        switch (op) {
          case '+': return typeof a === 'string' || typeof b === 'string' ? show(a) + show(b) : num(a, n.line) + num(b, n.line);
          case '-': return num(a, n.line) - num(b, n.line);
          case '*': return num(a, n.line) * num(b, n.line);
          case '/': { const d = num(b, n.line); if (d === 0) throw new CodeError('You can’t divide by 0.', n.line); return num(a, n.line) / d; }
          case '%': { const d = num(b, n.line); if (d === 0) throw new CodeError('You can’t divide by 0.', n.line); return num(a, n.line) % d; }
          case '==': return show(a) === show(b) && typeof a === typeof b;
          case '!=': return !(show(a) === show(b) && typeof a === typeof b);
          case '<': return num(a, n.line) < num(b, n.line);
          case '<=': return num(a, n.line) <= num(b, n.line);
          case '>': return num(a, n.line) > num(b, n.line);
          case '>=': return num(a, n.line) >= num(b, n.line);
        }
        throw new CodeError(`Unknown sign ${op}.`, n.line);
      }
      case 'call': return call(n.name as string, (n.args as Node[]).map((a) => evaluate(a, scope)), n.line, scope);
    }
    throw new CodeError('Something went wrong.', n.line);
  };

  const exec = (body: Node[], scope: Map<string, CodeValue>[]): void => {
    for (const n of body) {
      step(n.line);
      const top = scope[scope.length - 1] as Map<string, CodeValue>;
      switch (n.k) {
        case 'let': run.uses.variable = true; top.set(n.name as string, evaluate(n.value as Node, scope)); break;
        case 'set': {
          const s = lookup(scope, n.name as string);
          if (!s) throw new CodeError(`${n.name as string} has no value yet. Use let ${n.name as string} = … first.`, n.line);
          const v = evaluate(n.value as Node, scope);
          const old = s.get(n.name as string) as CodeValue;
          s.set(n.name as string, n.op === '=' ? v : n.op === '+=' ? (typeof old === 'string' || typeof v === 'string' ? show(old) + show(v) : num(old, n.line) + num(v, n.line)) : num(old, n.line) - num(v, n.line));
          run.uses.variable = true;
          break;
        }
        case 'if': run.uses.if = true; exec(truthy(evaluate(n.test as Node, scope)) ? (n.then as Node[]) : ((n.other as Node[] | null) ?? []), scope); break;
        case 'while': run.uses.loop = true; while (truthy(evaluate(n.test as Node, scope))) exec(n.body as Node[], scope); break;
        case 'repeat': {
          run.uses.loop = true;
          const times = num(evaluate(n.test as Node, scope), n.line);
          if (!Number.isInteger(times) || times < 0) throw new CodeError('repeat needs a whole number, like repeat (4).', n.line);
          for (let i = 0; i < times; i++) exec(n.body as Node[], scope);
          break;
        }
        case 'function': run.uses.function = true; functions.set(n.name as string, n); break;
        case 'return': throw new Return(n.value ? evaluate(n.value as Node, scope) : null);
        default: evaluate(n.value as Node, scope);
      }
    }
  };

  try {
    const program = parse(src);
    // Functions can be used before they are written.
    for (const n of program) if (n.k === 'function') { functions.set(n.name as string, n); run.uses.function = true; }
    exec(program, [new Map()]);
  } catch (e) {
    if (e instanceof CodeError) run.error = { message: e.message, line: e.line };
    else if (e instanceof Return) { /* a return at the top level just stops */ } else run.error = { message: 'Something went wrong.', line: 0 };
  }
  return run;
}

/** Runs a challenge's program in every world and applies its checks (the API applies the same). */
export function checkCode(scene: CodeScene, src: string, tests: CodeTest[]): CodeResult {
  const worlds = scene.kind === 'robot' ? (scene.worlds ?? []) : [undefined];
  const runs = worlds.map((w) => runCode(src, w));
  const checks: CodeCheck[] = [];
  const failed = runs.find((r) => r.error);
  checks.push({ key: 'runs', passed: !failed, message: failed?.error ? `Line ${failed.error.line}: ${failed.error.message}` : 'Your program runs.' });
  for (const t of tests) {
    switch (t.key) {
      case 'goal': {
        const ok = runs.every((r, i) => !r.error && r.robot && worlds[i]?.goal && r.robot.x === worlds[i]!.goal!.x && r.robot.y === worlds[i]!.goal!.y);
        checks.push({ key: 'goal', passed: ok, message: ok ? (worlds.length > 1 ? `The robot reaches the goal in all ${worlds.length} worlds.` : 'The robot reaches the goal.') : 'The robot hasn’t reached the goal (★) yet.' });
        break;
      }
      case 'painted': {
        const ok = runs.every((r) => !r.error && t.cells.every(([x, y]) => r.painted[`${x},${y}`]));
        checks.push({ key: 'painted', passed: ok, message: ok ? 'Every marked square is painted.' : `Paint all ${t.cells.length} marked squares.` });
        break;
      }
      case 'output': {
        const got = runs[0]?.output.map((l) => l.trim()) ?? [];
        const ok = !runs[0]?.error && got.length === t.lines.length && got.every((l, i) => l === (t.lines[i] ?? '').trim());
        checks.push({ key: 'output', passed: ok, message: ok ? 'The output is exactly right.' : `Expected: ${t.lines.join(' / ')}` });
        break;
      }
      case 'uses': {
        const ok = runs.some((r) => r.uses[t.what]);
        const word = { loop: 'a loop (repeat or while)', if: 'an if', function: 'a function', variable: 'a variable (let)' }[t.what];
        checks.push({ key: `uses_${t.what}`, passed: ok, message: ok ? `You used ${word}.` : `Use ${word}.` });
        break;
      }
      case 'max_lines': {
        const n = runs[0]?.lines ?? 0;
        checks.push({ key: 'max_lines', passed: n <= t.lines, message: n <= t.lines ? `${n} lines: neat.` : `${n} lines. Can you do it in ${t.lines} or fewer?` });
        break;
      }
    }
  }
  return { passed: checks.every((c) => c.passed), checks, runs, stats: { lines: runs[0]?.lines ?? 0, steps: runs.reduce((s, r) => s + r.steps, 0) } };
}
