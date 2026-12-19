<?php

declare(strict_types=1);

namespace App\Domain\Lum;

/**
 * Deterministic check of Lum AI's arithmetic (Sprint 5C, §5.2): every
 * "expression = number" claim in a reply is evaluated with exact fractions.
 * A wrong claim means the reply is regenerated or replaced; Lum never sends
 * maths it can't stand behind.
 */
final class MathsCheck
{
    /**
     * @return list<string> the claims that are wrong (empty when all are right or there are none)
     */
    public function wrongClaims(string $text): array
    {
        $norm = str_replace(['×', '÷', '−', '–', '·'], ['*', '/', '-', '-', '*'], $text);
        $norm = preg_replace('/(?<=\d)\s*[xX]\s*(?=\d)/', '*', $norm) ?? $norm;
        $norm = preg_replace('/(?<=\d),(?=\d{3}\b)/', '', $norm) ?? $norm; // 1,000 → 1000
        $norm = preg_replace('/(?<=\d) (?=\d{3}\b)/', '', $norm) ?? $norm;  // 10 000 → 10000 (SA style)
        $wrong = [];
        $num = '\d+(?:\.\d+)?';
        if (preg_match_all('/((?:[(]*'.$num.'[)]*\s*[-+*\/]\s*)+[(]*'.$num.'[)]*)\s*=\s*(-?'.$num.'(?:\s*\/\s*\d+)?)(?!\d|\.\d|\s*[-+*\/]\s*\d)/', $norm, $m, PREG_SET_ORDER) > 0) {
            foreach ($m as $claim) {
                $left = $this->evaluate($claim[1]);
                $right = $this->evaluate($claim[2]);
                if ($left === null || $right === null) {
                    continue;
                }
                if (abs($left - $right) > 1e-6 * max(1.0, abs($right))) {
                    $wrong[] = trim($claim[0]);
                }
            }
        }

        return $wrong;
    }

    /** Evaluates + - * / and brackets; null when it isn't a plain expression. */
    public function evaluate(string $expr): ?float
    {
        $tokens = preg_split('/\s*([-+*\/()])\s*/', trim($expr), -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        if ($tokens === false || $tokens === []) {
            return null;
        }
        $pos = 0;
        try {
            $value = $this->sum($tokens, $pos);
        } catch (\RuntimeException) {
            return null;
        }

        return $pos === count($tokens) ? $value : null;
    }

    /** @param list<string> $t */
    private function sum(array $t, int &$p): float
    {
        $v = $this->product($t, $p);
        while (isset($t[$p]) && ($t[$p] === '+' || $t[$p] === '-')) {
            $op = $t[$p++];
            $r = $this->product($t, $p);
            $v = $op === '+' ? $v + $r : $v - $r;
        }

        return $v;
    }

    /** @param list<string> $t */
    private function product(array $t, int &$p): float
    {
        $v = $this->atom($t, $p);
        while (isset($t[$p]) && ($t[$p] === '*' || $t[$p] === '/')) {
            $op = $t[$p++];
            $r = $this->atom($t, $p);
            if ($op === '/' && $r == 0.0) {
                throw new \RuntimeException('division by zero');
            }
            $v = $op === '*' ? $v * $r : $v / $r;
        }

        return $v;
    }

    /** @param list<string> $t */
    private function atom(array $t, int &$p): float
    {
        $tok = $t[$p] ?? throw new \RuntimeException('end');
        if ($tok === '(') {
            $p++;
            $v = $this->sum($t, $p);
            if (($t[$p] ?? null) !== ')') {
                throw new \RuntimeException('bracket');
            }
            $p++;

            return $v;
        }
        if ($tok === '-') {
            $p++;

            return -$this->atom($t, $p);
        }
        if (! is_numeric($tok)) {
            throw new \RuntimeException('not a number');
        }
        $p++;

        return (float) $tok;
    }
}
