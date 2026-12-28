/**
 * Sprint 24A (S24-4): for Lumora's translators.
 *   pnpm --filter @lumora/i18n catalogue export st > sesotho.csv
 *   pnpm --filter @lumora/i18n catalogue check sesotho.csv
 */
import { readFileSync } from 'node:fs';
import { fromCsv, qaIssues, toCsv } from '../src/index';

const [cmd, arg] = process.argv.slice(2);
if (cmd === 'export' && arg) process.stdout.write(toCsv(arg) + '\n');
else if (cmd === 'check' && arg) {
  const issues = qaIssues(fromCsv(readFileSync(arg, 'utf8')));
  for (const i of issues) process.stdout.write(`${i.problem}\t${i.key}\n`);
  process.exit(issues.length > 0 ? 1 : 0);
} else {
  process.stderr.write('Usage: catalogue export <locale> | catalogue check <file.csv>\n');
  process.exit(2);
}
