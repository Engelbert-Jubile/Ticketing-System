<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\BigRational;
use Brick\Math\Exception\DivisionByZeroException;
use Brick\Math\Exception\MathException;
use Brick\Math\Exception\RoundingNecessaryException;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use OverflowException;

final class ArithmeticAnswer
{
    private const MAX_DIGITS = 1000;

    private const DECIMAL_PLACES = 12;

    private const UNVERIFIED = 'Perhitungan ini belum bisa saya verifikasi. Coba tulis sebagai operasi numerik yang lengkap.';

    private array $tokens = [];

    private int $position = 0;

    public function answer(string $message, string $locale): ?string
    {
        $question = trim($message);
        $expression = preg_replace('/^(?:(?:tolong|please)\s+)?(?:hitung(?:kan|lah)?|berapa(?:kah)?(?:\s+hasil(?:nya)?(?:\s+dari)?)?|calculate|compute|what\s+is)\b\s*:?\s*/iu', '', $question);
        $expression = preg_replace('/\s*,?\s+berapa(?:kah)?(?:\s+hasilnya)?\s*\??$/iu', '', $expression);
        $prompted = $expression !== $question;
        $expression = $this->normalizeExpression(rtrim($expression, " \t\r\n=?"));

        preg_match_all('/(?:\d+(?:[.,]\d+)*|[.,]\d+)(?:e[+-]?\d+)?|sqrt|abs|[()+*\/^%!-]/', $expression, $matches);
        $tokens = $matches[0];
        if ($tokens === [] || implode('', $tokens) !== preg_replace('/\s+/u', '', $expression)) {
            return $this->isMathProblem($question) ? __(self::UNVERIFIED, [], $locale) : null;
        }
        if (! $prompted && ! preg_match('/[+*\/^%!\-]|sqrt|abs/', $expression)) {
            return null;
        }
        if (count($tokens) > 100) {
            return __('Hasilnya di luar rentang perhitungan.', [], $locale);
        }

        $this->tokens = array_map(fn (string $token) => $this->normalizeNumber($token, $locale), $tokens);
        $this->position = 0;
        try {
            if ($this->isStandaloneSquareRoot()) {
                $this->position++;

                return $this->formatSquareRoot($this->primary(), $locale);
            }

            $value = $this->sum();
            if ($this->peek() !== null) {
                return __(self::UNVERIFIED, [], $locale);
            }

            return $this->format($value, $locale);
        } catch (DivisionByZeroException) {
            return __('Pembagian dengan nol tidak terdefinisi.', [], $locale);
        } catch (OverflowException) {
            return __('Hasilnya di luar rentang perhitungan.', [], $locale);
        } catch (MathException|InvalidArgumentException) {
            return __(self::UNVERIFIED, [], $locale);
        }
    }

    private function normalizeExpression(string $expression): string
    {
        $expression = mb_strtolower(strtr($expression, ['×' => '*', '÷' => '/', '−' => '-', ':' => '/', '√' => 'sqrt ']));
        $expression = str_replace('**', '^', $expression);

        return preg_replace([
            '/(?<=[\d)%!])\s*x\s*(?=[\d(.,+\-])/u',
            '/%\s*(?:dari|of)\s+/u',
            '/\s+(?:ditambah|tambah|plus)\s+/u',
            '/\s+(?:dikurangi|kurang|minus)\s+/u',
            '/\s+(?:dikali(?:kan)?|kali|times|multiplied by)\s+/u',
            '/\s+(?:dibagi|bagi|divided by)\s+/u',
            '/\s+(?:pangkat|raised to)\s+/u',
            '/\bakar kuadrat(?: dari)?\s+/u',
        ], ['*', '% * ', ' + ', ' - ', ' * ', ' / ', ' ^ ', 'sqrt '], $expression);
    }

    private function isMathProblem(string $message): bool
    {
        if (preg_match('/\b(?:tiket|tickets?|tugas|tasks?|proyek|projects?|sla)\b/iu', $message)) {
            return false;
        }

        return preg_match('/[∫∑√]|(?:[=^].*\d|\d.*[=^])|\d\s*[+×*÷x]\s*[+-]?[\d(]|\b(?:integral|turunan|derivative|persamaan|equation|logaritma|logarithm|matriks|matrix|faktorial|factorial)\b.*\d|\b(?:hitung(?:kan|lah)?|calculate|compute)\b.*\d/iu', $message) === 1;
    }

    private function normalizeNumber(string $token, string $locale): string
    {
        [$mantissa, $exponent] = array_pad(explode('e', $token, 2), 2, null);
        [$group, $decimal] = $locale === 'id' ? ['.', ','] : [',', '.'];
        $grouped = '/^[1-9]\d{0,2}(?:'.preg_quote($group, '/').'\d{3})+(?:'.preg_quote($decimal, '/').'\d+)?$/D';
        if (preg_match($grouped, $mantissa)) {
            $mantissa = str_replace($group, '', $mantissa);
        }

        return str_replace(',', '.', $mantissa).($exponent === null ? '' : 'e'.$exponent);
    }

    private function peek(): ?string
    {
        return $this->tokens[$this->position] ?? null;
    }

    private function sum(): BigRational
    {
        $value = $this->product();
        while (in_array($operator = $this->peek(), ['+', '-'], true)) {
            $this->position++;
            $next = $this->product();
            $value = $this->bounded($operator === '+' ? $value->plus($next) : $value->minus($next));
        }

        return $value;
    }

    private function product(): BigRational
    {
        $value = $this->unary();
        while (in_array($operator = $this->peek(), ['*', '/'], true)) {
            $this->position++;
            $next = $this->unary();
            $value = $this->bounded($operator === '*' ? $value->multipliedBy($next) : $value->dividedBy($next));
        }

        return $value;
    }

    private function unary(): BigRational
    {
        if (in_array($sign = $this->peek(), ['+', '-'], true)) {
            $this->position++;

            $value = $this->unary();

            return $sign === '-' ? $value->negated() : $value;
        }

        $value = $this->operand();
        if ($this->peek() === '^') {
            $this->position++;
            $exponent = $this->unary();
            if ($exponent->abs()->isGreaterThan(self::MAX_DIGITS)) {
                throw new OverflowException;
            }
            $power = $exponent->toInt();
            if ($this->digits($value) * abs($power) > self::MAX_DIGITS) {
                throw new OverflowException;
            }
            $value = ($power < 0 ? $value->reciprocal() : $value)->power(abs($power));
        }

        return $value;
    }

    private function operand(): BigRational
    {
        $value = $this->primary();
        while (in_array($operator = $this->peek(), ['%', '!'], true)) {
            $this->position++;
            $value = $operator === '%' ? $this->bounded($value->dividedBy(100)) : $this->factorial($value);
        }

        return $value;
    }

    private function primary(): BigRational
    {
        $token = $this->peek();
        $this->position++;
        if ($token === '(') {
            $value = $this->sum();
            if ($this->peek() !== ')') {
                throw new InvalidArgumentException;
            }
            $this->position++;
        } elseif ($token === 'sqrt' || $token === 'abs') {
            $argument = $this->primary();
            $value = $token === 'sqrt' ? $this->squareRoot($argument) : $argument->abs();
        } elseif ($token !== null && is_numeric($token)) {
            if (preg_match('/e([+-]?\d+)$/D', $token, $parts) && abs((int) $parts[1]) > self::MAX_DIGITS) {
                throw new OverflowException;
            }
            $value = $this->bounded(BigRational::of($token));
        } else {
            throw new InvalidArgumentException;
        }

        return $value;
    }

    private function factorial(BigRational $value): BigRational
    {
        if ($value->isNegative()) {
            throw new InvalidArgumentException;
        }
        if ($value->isGreaterThan(400)) {
            throw new OverflowException;
        }

        $limit = $value->toInt();
        $result = BigInteger::one();
        for ($factor = 2; $factor <= $limit; $factor++) {
            $result = $result->multipliedBy($factor);
        }

        return $result->toBigRational();
    }

    private function squareRoot(BigRational $value): BigRational
    {
        $numerator = $value->getNumerator()->sqrt();
        $denominator = $value->getDenominator()->sqrt();
        if (! $numerator->power(2)->isEqualTo($value->getNumerator()) || ! $denominator->power(2)->isEqualTo($value->getDenominator())) {
            throw new InvalidArgumentException;
        }

        return $numerator->toBigRational()->dividedBy($denominator);
    }

    private function isStandaloneSquareRoot(): bool
    {
        if ($this->peek() !== 'sqrt') {
            return false;
        }

        if (count($this->tokens) === 2 && is_numeric($this->tokens[1])) {
            return true;
        }
        if (($this->tokens[1] ?? null) !== '(') {
            return false;
        }

        $depth = 0;
        foreach (array_slice($this->tokens, 1, null, true) as $index => $token) {
            $depth += match ($token) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };
            if ($depth === 0) {
                return $index === array_key_last($this->tokens);
            }
        }

        return false;
    }

    private function formatSquareRoot(BigRational $value, string $locale): string
    {
        try {
            return $this->format($this->squareRoot($value), $locale);
        } catch (InvalidArgumentException) {
            // Keep one guard digit for rounding the root without floating-point math.
            $scale = self::DECIMAL_PLACES + 1;
            $shifted = $value->getNumerator()->multipliedBy(BigInteger::of(10)->power(2 * $scale));
            $scaledRoot = $shifted->quotient($value->getDenominator())->sqrt();
            $approximation = BigDecimal::ofUnscaledValue($scaledRoot, $scale)->toScale(self::DECIMAL_PLACES, RoundingMode::HALF_UP);
            $result = '√('.$value.')';
            if (! $approximation->isZero()) {
                $result .= ' ≈ '.rtrim(rtrim((string) $approximation, '0'), '.');
            }

            return $locale === 'id' ? str_replace('.', ',', $result) : $result;
        }
    }

    private function bounded(BigRational $value): BigRational
    {
        $value = $value->simplified();
        if ($this->digits($value) > self::MAX_DIGITS) {
            throw new OverflowException;
        }

        return $value;
    }

    private function digits(BigRational $value): int
    {
        return max(strlen((string) $value->getNumerator()->abs()), strlen((string) $value->getDenominator()));
    }

    private function format(BigRational $value, string $locale): string
    {
        try {
            $result = (string) $value->toBigDecimal();
        } catch (RoundingNecessaryException) {
            $approximation = rtrim(rtrim((string) $value->toScale(self::DECIMAL_PLACES, RoundingMode::HALF_EVEN), '0'), '.');
            $result = (string) $value;
            if ($approximation !== '0') {
                $result .= ' ≈ '.$approximation;
            }
        }

        return $locale === 'id' ? str_replace('.', ',', $result) : $result;
    }
}
