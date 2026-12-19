<?php

declare(strict_types=1);

namespace App\Domain\Content;

/**
 * Deterministic arithmetic check for answer keys (S3-9, "maths verify").
 *
 * The generator gives every numeric answer a `check_expression` such as
 * "3/4 + 1/8" or "(12 - 4) * 2.5". This evaluates it with a small parser
 * (numbers, + - * / ^, %, parentheses, unary minus; no functions, no
 * variables, nothing executed) and compares it with the stated answer.
 */
final class MathsVerifier
{
    /** @var list<string> */
    private array $tokens = [];

    private int $pos = 0;

    /** @throws \InvalidArgumentException on an expression it cannot read */
    public function evaluate(string $expression): float
    {
        $expr = str_replace(['×', '÷', '−', ' ', ','], ['*', '/', '-', '', '.'], $expression);
        if ($expr === '' || preg_match('/^[0-9.+\-*\/^%()]+$/', $expr) !== 1) {
            throw new \InvalidArgumentException('The check expression may only use numbers, + - × ÷ ^ % and brackets.');
        }
        preg_match_all('/\d+(?:\.\d+)?|[+\-*\/^%()]/', $expr, $m);
        $this->tokens = $m[0];
        $this->pos = 0;
        $value = $this->sum();
        if ($this->pos !== count($this->tokens)) {
            throw new \InvalidArgumentException('The check expression could not be read.');
        }
        if (! is_finite($value)) {
            throw new \InvalidArgumentException('The check expression does not give a number.');
        }

        return $value;
    }

    /** Reads "3/4", "1 1/2", "0.75", "0,75", "75%", "R12.50", "12 cm" as a number. */
    public function parseAnswer(string|int|float $answer): ?float
    {
        if (is_int($answer) || is_float($answer)) {
            return (float) $answer;
        }
        $a = trim((string) preg_replace('/\s*(cm|mm|km|m|kg|g|ml|l|°|degrees)$/i', '', trim($answer)));
        $a = trim((string) preg_replace('/^R\s*/', '', $a));
        $a = str_replace(',', '.', $a);
        if (preg_match('/^-?\d+(?:\.\d+)?$/', $a) === 1) {
            return (float) $a;
        }
        if (preg_match('/^(-?\d+(?:\.\d+)?)\s*%$/', $a, $m) === 1) {
            return (float) $m[1] / 100;
        }
        if (preg_match('/^(-?)(?:(\d+)\s+)?(\d+)\s*\/\s*(\d+)$/', $a, $m) === 1 && (int) $m[4] !== 0) {
            $v = (int) ($m[2] !== '' ? $m[2] : 0) + (int) $m[3] / (int) $m[4];

            return $m[1] === '-' ? -$v : $v;
        }

        return null;
    }

    public function equal(float $a, float $b, float $tolerance = 0.0): bool
    {
        return abs($a - $b) <= max($tolerance, 1e-9 * max(1.0, abs($a), abs($b)));
    }

    private function sum(): float
    {
        $v = $this->product();
        while (in_array($this->peek(), ['+', '-'], true)) {
            $op = $this->next();
            $r = $this->product();
            $v = $op === '+' ? $v + $r : $v - $r;
        }

        return $v;
    }

    private function product(): float
    {
        $v = $this->power();
        while (in_array($this->peek(), ['*', '/'], true)) {
            $op = $this->next();
            $r = $this->power();
            if ($op === '/' && $r == 0.0) {
                throw new \InvalidArgumentException('Division by zero.');
            }
            $v = $op === '*' ? $v * $r : $v / $r;
        }

        return $v;
    }

    private function power(): float
    {
        $base = $this->unary();
        if ($this->peek() === '^') {
            $this->next();

            return $base ** $this->power();
        }

        return $base;
    }

    private function unary(): float
    {
        if ($this->peek() === '-') {
            $this->next();

            return -$this->unary();
        }
        if ($this->peek() === '+') {
            $this->next();

            return $this->unary();
        }
        $v = $this->atom();
        while ($this->peek() === '%') {
            $this->next();
            $v /= 100;
        }

        return $v;
    }

    private function atom(): float
    {
        $t = $this->next();
        if ($t === '(') {
            $v = $this->sum();
            if ($this->next() !== ')') {
                throw new \InvalidArgumentException('A bracket is not closed.');
            }

            return $v;
        }
        if ($t !== null && is_numeric($t)) {
            return (float) $t;
        }

        throw new \InvalidArgumentException('The check expression could not be read.');
    }

    private function peek(): ?string
    {
        return $this->tokens[$this->pos] ?? null;
    }

    private function next(): ?string
    {
        return $this->tokens[$this->pos++] ?? null;
    }
}
