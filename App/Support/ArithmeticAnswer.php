<?php

namespace App\Support;

use DivisionByZeroError;
use InvalidArgumentException;

final class ArithmeticAnswer
{
    private array $tokens = [];

    private int $position = 0;

    public function answer(string $message, string $locale): ?string
    {
        $expression = preg_replace('/^(?:tolong\s+)?(?:hitung(?:kan)?|berapa(?:kah)?(?:\s+hasil(?:nya)?(?:\s+dari)?)?|calculate|compute|what\s+is)\s*:?\s*/iu', '', trim($message));
        $expression = rtrim($expression, " \t\r\n=?");
        $expression = strtr($expression, ['×' => '*', '÷' => '/', '−' => '-']);
        $expression = preg_replace('/%\s+(?:dari|of)\s+/iu', '% * ', $expression);

        if (! preg_match('/[+*\/^%\-]/', $expression)) {
            return null;
        }

        preg_match_all('/\d+(?:[.,]\d+)*|[.,]\d+|[()+*\/^%\-]/', $expression, $matches);
        $tokens = $matches[0];
        if (count($tokens) > 100 || implode('', $tokens) !== preg_replace('/\s+/u', '', $expression)) {
            return null;
        }

        $this->tokens = array_map(fn (string $token) => $this->normalizeNumber($token, $locale), $tokens);
        $this->position = 0;
        try {
            $value = $this->sum();
            if ($this->peek() !== null) {
                return null;
            }
        } catch (DivisionByZeroError) {
            return __('Pembagian dengan nol tidak terdefinisi.', [], $locale);
        } catch (InvalidArgumentException) {
            return null;
        }

        if (! is_finite($value)) {
            return __('Hasilnya di luar rentang perhitungan.', [], $locale);
        }

        $result = sprintf('%.15g', $value == 0 ? 0 : $value);

        return $locale === 'id' ? str_replace('.', ',', $result) : $result;
    }

    private function normalizeNumber(string $token, string $locale): string
    {
        [$group, $decimal] = $locale === 'id' ? ['.', ','] : [',', '.'];
        $grouped = '/^\d{1,3}(?:'.preg_quote($group, '/').'\d{3})+(?:'.preg_quote($decimal, '/').'\d+)?$/D';
        if (preg_match($grouped, $token)) {
            $token = str_replace($group, '', $token);
        }

        return str_replace(',', '.', $token);
    }

    private function peek(): ?string
    {
        return $this->tokens[$this->position] ?? null;
    }

    private function sum(): float
    {
        $value = $this->product();
        while (in_array($operator = $this->peek(), ['+', '-'], true)) {
            $this->position++;
            $next = $this->product();
            $value = $operator === '+' ? $value + $next : $value - $next;
        }

        return $value;
    }

    private function product(): float
    {
        $value = $this->unary();
        while (in_array($operator = $this->peek(), ['*', '/'], true)) {
            $this->position++;
            $next = $this->unary();
            $value = $operator === '*' ? $value * $next : $value / $next;
        }

        return $value;
    }

    private function unary(): float
    {
        if (in_array($sign = $this->peek(), ['+', '-'], true)) {
            $this->position++;

            return ($sign === '-' ? -1 : 1) * $this->unary();
        }

        $value = $this->operand();
        if ($this->peek() === '^') {
            $this->position++;
            $value **= $this->unary();
        }

        return $value;
    }

    private function operand(): float
    {
        $token = $this->peek();
        $this->position++;
        if ($token === '(') {
            $value = $this->sum();
            if ($this->peek() !== ')') {
                throw new InvalidArgumentException;
            }
            $this->position++;
        } elseif ($token !== null && is_numeric($token)) {
            $value = (float) $token;
        } else {
            throw new InvalidArgumentException;
        }

        if ($this->peek() === '%') {
            $this->position++;
            $value /= 100;
        }

        return $value;
    }
}
