<?php

namespace Tests\Unit;

use App\Services\Materials\MaterialFormula;
use App\Services\Materials\MaterialFormulaException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Same cases as the app's custom_formula_test.dart (tests/Fixtures copy of docs/api vectors). */
class MaterialFormulaTest extends TestCase
{
    public static function vectors(): array
    {
        $json = json_decode((string) file_get_contents(__DIR__.'/../Fixtures/material_formula_test_vectors.json'), true);
        $cases = [];
        foreach ($json['cases'] as $i => $case) {
            $cases["#{$i} ".$case['formula']] = [$case];
        }

        return $cases;
    }

    #[DataProvider('vectors')]
    public function test_shared_vector(array $case): void
    {
        try {
            $value = MaterialFormula::parse($case['formula'])->evaluate($case['inputs']);
        } catch (MaterialFormulaException $e) {
            $this->assertArrayHasKey('error', $case, "Tidak diharapkan galat: {$e->errorCode} ({$e->getMessage()})");
            $this->assertSame($case['error'], $e->errorCode);

            return;
        }

        $this->assertArrayNotHasKey('error', $case, 'Seharusnya galat '.($case['error'] ?? ''));
        $this->assertEqualsWithDelta((float) $case['expected'], $value, 1e-9);
    }

    public function test_variables_vectors_match_the_parser(): void
    {
        $json = json_decode((string) file_get_contents(__DIR__.'/../Fixtures/material_formula_test_vectors.json'), true);
        $this->assertSame($json['variables'], MaterialFormula::VARIABLES);
    }

    public function test_too_long_and_validate_helper(): void
    {
        $this->assertSame('tooLong', MaterialFormula::validate(str_repeat('1+', 100).'1')?->errorCode);
        $this->assertNull(MaterialFormula::validate('keliling * 1 + jumlah_pintu * -0.8'));
        // Division by zero only shows when computing, so validation lets it pass (same as the app).
        $this->assertNull(MaterialFormula::validate('luas_lantai / jumlah_kolom'));
        $this->assertSame(['luas_lantai', 'jumlah_kolom'], MaterialFormula::parse('luas_lantai / jumlah_kolom')->variables());
    }
}
