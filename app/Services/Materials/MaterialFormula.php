<?php

namespace App\Services\Materials;

/**
 * Safe arithmetic formula for user-made materials ("Material Saya"), mirroring the app's
 * custom_formula.dart. Never eval: the text is tokenized, parsed by recursive descent into
 * a small tree, then computed.
 *
 *   expr := term (('+'|'-') term)* ; term := unary (('*'|'/') unary)*
 *   unary := ('+'|'-') unary | primary ; primary := number | name | '(' expr ')'
 *
 * Shared cases: tests/Fixtures/material_formula_test_vectors.json (copy of the app repo's docs/api file).
 */
final class MaterialFormula
{
    public const MAX_LENGTH = 200;

    public const MAX_DEPTH = 20;

    public const VARIABLES = [
        'luas_dinding', 'luas_lantai', 'luas_plafon', 'keliling',
        'jumlah_pintu', 'jumlah_jendela', 'jumlah_kolom',
    ];

    /** @var list<array{type: string, pos: int, value?: float, text?: string}> */
    private array $tokens;

    private int $i = 0;

    private int $depth = 0;

    /** @var array<string, true> */
    private array $used = [];

    /** @param array<mixed> $root */
    private function __construct(public readonly string $source, private array $root = []) {}

    /** @throws MaterialFormulaException */
    public static function parse(string $source): self
    {
        $text = trim($source);
        if ($text === '') {
            throw new MaterialFormulaException('empty', 'Rumus masih kosong.');
        }
        if (mb_strlen($text) > self::MAX_LENGTH) {
            throw new MaterialFormulaException('tooLong', 'Rumus terlalu panjang (maksimal '.self::MAX_LENGTH.' karakter).');
        }

        $formula = new self($text);
        $formula->tokens = self::tokenize($text);
        $formula->root = $formula->parseAll();

        return $formula;
    }

    /** Null when valid, otherwise the error. */
    public static function validate(string $source): ?MaterialFormulaException
    {
        try {
            self::parse($source);

            return null;
        } catch (MaterialFormulaException $e) {
            return $e;
        }
    }

    /** @return list<string> variable names this formula uses */
    public function variables(): array
    {
        return array_keys($this->used);
    }

    /**
     * Missing variables count as 0.
     *
     * @param  array<string, float|int>  $values
     *
     * @throws MaterialFormulaException on division by zero or a non-finite result
     */
    public function evaluate(array $values): float
    {
        $v = $this->eval($this->root, $values);
        if (! is_finite($v)) {
            throw new MaterialFormulaException('notFinite', 'Hasil rumus tidak masuk akal (terlalu besar).');
        }

        return $v;
    }

    // --- Tokenizer -----------------------------------------------------------------

    /** @return list<array{type: string, pos: int, value?: float, text?: string}> */
    private static function tokenize(string $s): array
    {
        $chars = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $n = count($chars);
        $isDigit = fn (string $c): bool => $c >= '0' && $c <= '9' && strlen($c) === 1;
        $isNameStart = fn (string $c): bool => strlen($c) === 1 && (ctype_alpha($c) || $c === '_');
        $ops = ['+' => 'plus', '-' => 'minus', '−' => 'minus', '*' => 'times', '×' => 'times',
            '/' => 'divide', '÷' => 'divide', '(' => 'lParen', ')' => 'rParen'];

        $out = [];
        $i = 0;
        while ($i < $n) {
            $c = $chars[$i];
            $pos = $i + 1;
            if (in_array($c, [' ', "\t", "\n", "\r"], true)) {
                $i++;

                continue;
            }
            if ($isDigit($c) || (($c === '.' || $c === ',') && $i + 1 < $n && $isDigit($chars[$i + 1]))) {
                $start = $i;
                $seps = 0;
                while ($i < $n && ($isDigit($chars[$i]) || $chars[$i] === '.' || $chars[$i] === ',')) {
                    if ($chars[$i] === '.' || $chars[$i] === ',') {
                        $seps++;
                    }
                    $i++;
                }
                $original = implode('', array_slice($chars, $start, $i - $start));
                $raw = str_replace(',', '.', $original);
                if ($seps > 1 || str_ends_with($raw, '.') || ! is_numeric($raw)) {
                    throw new MaterialFormulaException('badNumber', "Angka \"{$original}\" tidak bisa dibaca (posisi {$pos}).", $pos);
                }
                $out[] = ['type' => 'number', 'pos' => $pos, 'value' => (float) $raw];

                continue;
            }
            if ($isNameStart($c)) {
                $start = $i;
                while ($i < $n && ($isNameStart($chars[$i]) || $isDigit($chars[$i]))) {
                    $i++;
                }
                $out[] = ['type' => 'name', 'pos' => $pos, 'text' => strtolower(implode('', array_slice($chars, $start, $i - $start)))];

                continue;
            }
            if (! isset($ops[$c])) {
                throw new MaterialFormulaException(
                    'unknownChar',
                    "Tanda \"{$c}\" tidak boleh dipakai (posisi {$pos}). Pakai angka, + − × ÷, kurung, dan nama ukuran.",
                    $pos,
                );
            }
            $out[] = ['type' => $ops[$c], 'pos' => $pos];
            $i++;
        }
        $out[] = ['type' => 'end', 'pos' => $n + 1];

        return $out;
    }

    // --- Parser ----------------------------------------------------------------------

    private function peek(): array
    {
        return $this->tokens[$this->i];
    }

    private function parseAll(): array
    {
        $node = $this->expr();
        $t = $this->peek();
        if ($t['type'] === 'rParen') {
            throw new MaterialFormulaException('extraCloseParen', "Ada kurung tutup \")\" yang berlebih (posisi {$t['pos']}).", $t['pos']);
        }
        if ($t['type'] !== 'end') {
            throw new MaterialFormulaException(
                'unexpectedToken',
                "Di posisi {$t['pos']} ditunggu tanda + − × ÷. Mungkin ada tanda kali yang terlewat?",
                $t['pos'],
            );
        }

        return $node;
    }

    private function enter(int $pos): void
    {
        if (++$this->depth > self::MAX_DEPTH) {
            throw new MaterialFormulaException('tooDeep', "Rumus terlalu bertingkat (posisi {$pos}).", $pos);
        }
    }

    private function expr(): array
    {
        $left = $this->term();
        while (in_array($this->peek()['type'], ['plus', 'minus'], true)) {
            $op = $this->tokens[$this->i++];
            $left = ['bin', $op['type'], $left, $this->term(), $op['pos']];
        }

        return $left;
    }

    private function term(): array
    {
        $left = $this->unary();
        while (in_array($this->peek()['type'], ['times', 'divide'], true)) {
            $op = $this->tokens[$this->i++];
            $left = ['bin', $op['type'], $left, $this->unary(), $op['pos']];
        }

        return $left;
    }

    private function unary(): array
    {
        $t = $this->peek();
        if ($t['type'] === 'plus' || $t['type'] === 'minus') {
            $this->i++;
            $this->enter($t['pos']);
            $inner = $this->unary();
            $this->depth--;

            return $t['type'] === 'minus' ? ['neg', $inner] : $inner;
        }

        return $this->primary();
    }

    private function primary(): array
    {
        $t = $this->tokens[$this->i];
        switch ($t['type']) {
            case 'number':
                $this->i++;

                return ['num', $t['value']];
            case 'name':
                $this->i++;
                if (! in_array($t['text'], self::VARIABLES, true)) {
                    throw new MaterialFormulaException(
                        'unknownVariable',
                        "Nama \"{$t['text']}\" tidak dikenal (posisi {$t['pos']}). Pakai: ".implode(', ', self::VARIABLES).'.',
                        $t['pos'],
                    );
                }
                $this->used[$t['text']] = true;

                return ['var', $t['text']];
            case 'lParen':
                $this->i++;
                $this->enter($t['pos']);
                $inner = $this->expr();
                $this->depth--;
                if ($this->peek()['type'] !== 'rParen') {
                    throw new MaterialFormulaException('missingCloseParen', "Kurung buka \"(\" di posisi {$t['pos']} belum ditutup.", $t['pos']);
                }
                $this->i++;

                return $inner;
            case 'end':
                throw new MaterialFormulaException(
                    'unexpectedEnd',
                    'Rumus belum selesai: setelah tanda terakhir harus ada angka atau nama ukuran.',
                    $t['pos'],
                );
            case 'rParen':
                if ($this->hasOpenBefore()) {
                    throw new MaterialFormulaException('unexpectedToken', "Kurung kosong atau tanda sebelum \")\" belum diisi (posisi {$t['pos']}).", $t['pos']);
                }
                throw new MaterialFormulaException('extraCloseParen', "Ada kurung tutup \")\" yang berlebih (posisi {$t['pos']}).", $t['pos']);
            default:
                throw new MaterialFormulaException(
                    'unexpectedToken',
                    "Di posisi {$t['pos']} ditunggu angka, nama ukuran, atau \"(\". Ada dua tanda hitung berurutan?",
                    $t['pos'],
                );
        }
    }

    private function hasOpenBefore(): bool
    {
        $open = 0;
        for ($k = 0; $k < $this->i; $k++) {
            if ($this->tokens[$k]['type'] === 'lParen') {
                $open++;
            }
            if ($this->tokens[$k]['type'] === 'rParen') {
                $open--;
            }
        }

        return $open > 0;
    }

    // --- Tree ------------------------------------------------------------------------

    private function eval(array $node, array $values): float
    {
        switch ($node[0]) {
            case 'num':
                return $node[1];
            case 'var':
                $x = (float) ($values[$node[1]] ?? 0.0);

                return is_finite($x) ? $x : 0.0;
            case 'neg':
                return -$this->eval($node[1], $values);
        }

        [, $op, $left, $right, $pos] = $node;
        $a = $this->eval($left, $values);
        $b = $this->eval($right, $values);

        return match ($op) {
            'plus' => $a + $b,
            'minus' => $a - $b,
            'times' => $a * $b,
            'divide' => $b == 0.0
                ? throw new MaterialFormulaException('divisionByZero', "Pembagian dengan nol di posisi {$pos}. Cek ukuran yang dipakai.", $pos)
                : $a / $b,
        };
    }
}
