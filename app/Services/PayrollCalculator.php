<?php

namespace App\Services;

/** Works out one payslip. It only does arithmetic, in whole shillings, and reads nothing from the database. */
class PayrollCalculator
{
    /** @param array<string, mixed> $rates see config/payroll.php */
    public function __construct(private array $rates) {}

    /** Part of an amount, in basis points, rounded to the nearest shilling. */
    public static function share(int $amount, int $basisPoints): int
    {
        return intdiv($amount * $basisPoints + 5000, 10000);
    }

    public static function prorate(int $amount, int $days, int $of): int
    {
        return $days >= $of ? $amount : intdiv($amount * $days * 2 + $of, $of * 2);
    }

    public function paye(int $taxable, string $taxStatus): int
    {
        if ($taxStatus !== 'resident') {
            return self::share($taxable, $this->rates[$taxStatus]);
        }

        $tax = 0;
        $bands = $this->rates['paye_bands'];

        foreach ($bands as $i => $band) {
            $upTo = min($taxable, $bands[$i + 1]['over'] ?? $taxable);
            $tax += max(0, $upTo - $band['over']) * $band['rate'];
        }

        return intdiv($tax + 5000, 10000);
    }

    public function overtime(int $basic, int $minutes, string $kind): int
    {
        $divisor = $this->rates['hours_per_month'] * 60 * 10000;

        return intdiv($basic * $minutes * $this->rates["overtime_{$kind}"] * 2 + $divisor, $divisor * 2);
    }

    /**
     * @param  array{basic: int, tax_status: string, nssf: bool, heslb: bool}  $employee  basic: what is earned this month
     * @param  list<array{name: string, amount: int, taxable: bool, pensionable: bool}>  $earnings  besides the basic salary
     * @param  list<array{name: string, amount: int, before_tax: bool}>  $deductions
     * @param  list<array{name: string, amount: int, loan_id: int}>  $loans  reduced when the pay cannot carry them
     * @return array<string, mixed>
     */
    public function payslip(array $employee, array $earnings, array $deductions, array $loans): array
    {
        $basic = $employee['basic'];
        $sum = fn (array $rows, ?string $only = null) => array_sum(array_column($only ? array_filter($rows, fn ($r) => $r[$only]) : $rows, 'amount'));

        $gross = $basic + $sum($earnings);
        $pensionable = $basic + $sum($earnings, 'pensionable');
        $nssf = $employee['nssf'] ? self::share($pensionable, $this->rates['nssf_employee']) : 0;
        $taxable = max(0, $basic + $sum($earnings, 'taxable') - $nssf - $sum($deductions, 'before_tax'));
        $paye = $this->paye($taxable, $employee['tax_status']);
        $heslb = $employee['heslb'] ? self::share($this->rates['heslb_base'] === 'gross' ? $gross : $basic, $this->rates['heslb']) : 0;
        $net = $gross - $nssf - $paye - $heslb - $sum($deductions);

        foreach ($loans as $i => $loan) {
            $loans[$i]['amount'] = min($loan['amount'], max(0, $net));
            $net -= $loans[$i]['amount'];
        }

        $loans = array_values(array_filter($loans, fn ($l) => $l['amount'] > 0));

        return [
            'basic' => $basic, 'gross' => $gross, 'pensionable' => $pensionable, 'taxable' => $taxable, 'paye' => $paye,
            'nssf_employee' => $nssf, 'nssf_employer' => $employee['nssf'] ? self::share($pensionable, $this->rates['nssf_employer']) : 0,
            'wcf' => self::share($gross, $this->rates['wcf']), 'heslb' => $heslb,
            'other_deductions' => $sum($deductions) + $sum($loans), 'net' => $net,
            'lines' => [
                ...array_map(fn ($e) => ['type' => 'earning', 'name' => $e['name'], 'amount' => $e['amount']], $earnings),
                ...array_map(fn ($d) => ['type' => 'deduction', 'name' => $d['name'], 'amount' => $d['amount']], $deductions),
                ...array_map(fn ($l) => ['type' => 'deduction', 'name' => $l['name'], 'amount' => $l['amount'], 'loan_id' => $l['loan_id']], $loans),
            ],
        ];
    }
}
