<?php

namespace Tests\Unit;

use App\Services\PayrollCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PayrollCalculatorTest extends TestCase
{
    private function calculator(array $rates = []): PayrollCalculator
    {
        return new PayrollCalculator([...require __DIR__.'/../../config/payroll.php', ...$rates]);
    }

    /** The fixed amounts printed in the TRA table: 20,000, 68,000 and 128,000 at the top of each band. */
    public static function tax(): array
    {
        return [[0, 0], [270000, 0], [270001, 0], [300000, 2400], [520000, 20000], [760000, 68000], [1000000, 128000], [1000010, 128003], [2000000, 428000]];
    }

    #[DataProvider('tax')]
    public function test_resident_tax_follows_the_tra_table(int $taxable, int $paye): void
    {
        $this->assertSame($paye, $this->calculator()->paye($taxable, 'resident'));
    }

    public function test_flat_tax_for_non_residents_and_second_jobs(): void
    {
        $this->assertSame([150000, 300000], [$this->calculator()->paye(1000000, 'non_resident'), $this->calculator()->paye(1000000, 'secondary')]);
    }

    public function test_a_full_payslip(): void
    {
        $slip = $this->calculator()->payslip(
            ['basic' => 1000000, 'tax_status' => 'resident', 'nssf' => true, 'heslb' => true],
            [['name' => 'Housing', 'amount' => 200000, 'taxable' => true, 'pensionable' => true], ['name' => 'Per diem', 'amount' => 50000, 'taxable' => false, 'pensionable' => false]],
            [['name' => 'Union', 'amount' => 20000, 'before_tax' => false]],
            [['name' => 'Loan', 'amount' => 100000, 'loan_id' => 1]],
        );
        // NSSF 10% of 1,200,000; taxable 1,080,000; PAYE 128,000 + 30% of 80,000; HESLB 15% of the basic salary.
        $this->assertSame([1250000, 120000, 1080000, 152000, 150000, 120000, 120000, 6250], [$slip['gross'], $slip['nssf_employee'], $slip['taxable'], $slip['paye'], $slip['heslb'], $slip['other_deductions'], $slip['nssf_employer'], $slip['wcf']]);
        $this->assertSame(1250000 - 120000 - 152000 - 150000 - 120000, $slip['net']);
    }

    public function test_loans_never_push_the_pay_below_zero(): void
    {
        $slip = $this->calculator()->payslip(['basic' => 100000, 'tax_status' => 'resident', 'nssf' => true, 'heslb' => false], [], [], [
            ['name' => 'A', 'amount' => 60000, 'loan_id' => 1], ['name' => 'B', 'amount' => 60000, 'loan_id' => 2], ['name' => 'C', 'amount' => 1, 'loan_id' => 3]]);
        $this->assertSame(0, $slip['net']);
        $this->assertSame([60000, 30000], array_column($slip['lines'], 'amount'));
    }

    public function test_overtime_and_part_months(): void
    {
        // 975,000 / 195 h = 5,000 an hour.
        $this->assertSame([15000, 20000, 15750], [$this->calculator()->overtime(975000, 120, 'normal'), $this->calculator()->overtime(975000, 120, 'rest_day'), $this->calculator()->overtime(975000, 120, 'night')]);
        $this->assertSame([500000, 333333, 1000000], [PayrollCalculator::prorate(1000000, 11, 22), PayrollCalculator::prorate(1000000, 1, 3), PayrollCalculator::prorate(1000000, 22, 22)]);
    }
}
