<?php

namespace Tests\Unit;

use App\Support\PromoDiscountAllocator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The frontend cart (resources/js) must produce the same numbers: the shared
 * cases live in tests/fixtures/promo-allocation-cases.json and are also
 * asserted by the Vitest suite.
 */
class PromoDiscountAllocatorTest extends TestCase
{
    public function test_empty_input_returns_empty_array(): void
    {
        $this->assertSame([], PromoDiscountAllocator::allocate([], 10));
    }

    public function test_zero_percent_allocates_nothing(): void
    {
        $this->assertSame([0, 0], PromoDiscountAllocator::allocate([1000, 2550], 0));
    }

    public function test_single_line_gets_the_rounded_order_discount(): void
    {
        $this->assertSame([1000], PromoDiscountAllocator::allocate([10000], 10));
        // 10% of 12.35 = 1.235 -> rounds half up to 1.24.
        $this->assertSame([124], PromoDiscountAllocator::allocate([1235], 10));
        // 0.5 cent rounds up.
        $this->assertSame([1], PromoDiscountAllocator::allocate([5], 10));
        // 0.4 cent rounds down.
        $this->assertSame([0], PromoDiscountAllocator::allocate([4], 10));
    }

    public function test_ties_go_to_the_earliest_line(): void
    {
        // Each line: 10% of 333 = 33.3 cents (equal remainders).
        // Total: 10% of 999 = 99.9 -> 100. Floors sum to 99, the extra cent goes to the first line.
        $this->assertSame([34, 33, 33], PromoDiscountAllocator::allocate([333, 333, 333], 10));
    }

    public function test_largest_remainder_wins(): void
    {
        // 7% of 1015 = 71.05, 7% of 1090 = 76.30, 7% of 1013 = 70.91; total 3118 * 7% = 218.26 -> 218.
        // Floors: 71 + 76 + 70 = 217, one extra cent to the largest remainder (third line: .91).
        $this->assertSame([71, 76, 71], PromoDiscountAllocator::allocate([1015, 1090, 1013], 7));
    }

    public function test_keys_are_preserved_and_sorted(): void
    {
        $result = PromoDiscountAllocator::allocate([5 => 1000, 2 => 2000], 10);

        $this->assertSame([2 => 200, 5 => 100], $result);
    }

    /**
     * @return iterable<string, array{0: list<int>, 1: int}>
     */
    public static function sumCases(): iterable
    {
        yield 'mixed' => [[19999, 1, 1, 4567, 333], 13];
        yield 'many tiny lines' => [array_fill(0, 50, 1), 50];
        yield 'max discount' => [[9999, 12345, 7], 90];
        yield 'one percent' => [[101, 202, 303], 1];
        yield 'large' => [[99999900, 1234567], 37];
    }

    #[DataProvider('sumCases')]
    public function test_allocations_sum_to_rounded_order_discount_and_never_exceed_line(array $lines, int $percent): void
    {
        $result = PromoDiscountAllocator::allocate($lines, $percent);
        $expected = intdiv(array_sum($lines) * $percent + 50, 100);

        $this->assertSame($expected, array_sum($result));
        foreach ($lines as $i => $line) {
            $this->assertGreaterThanOrEqual(0, $result[$i]);
            $this->assertLessThanOrEqual($line, $result[$i]);
            // Each line is within one cent of its exact share.
            $this->assertLessThan(1.0, abs($result[$i] - $line * $percent / 100));
        }
    }

    public function test_shared_fixture_cases_match(): void
    {
        $path = dirname(__DIR__).'/fixtures/promo-allocation-cases.json';
        $cases = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        $this->assertNotEmpty($cases);
        foreach ($cases as $case) {
            $this->assertSame(
                $case['expected'],
                PromoDiscountAllocator::allocate($case['lines'], $case['percent']),
                $case['name']
            );
        }
    }
}
