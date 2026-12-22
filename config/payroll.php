<?php

/**
 * Starting values for employees in mainland Tanzania, checked in December 2026.
 * The office changes them under Payroll > Rates when the law changes. Rates are basis points: 1000 is 10%.
 */
return [
    // Tax is worked out band by band: the rate applies to the part of the taxable pay above "over".
    'paye_bands' => [
        ['over' => 0, 'rate' => 0],
        ['over' => 270000, 'rate' => 800],
        ['over' => 520000, 'rate' => 2000],
        ['over' => 760000, 'rate' => 2500],
        ['over' => 1000000, 'rate' => 3000],
    ],
    'non_resident' => 1500,
    'secondary' => 3000,
    'nssf_employee' => 1000,
    'nssf_employer' => 1000,
    'wcf' => 50,
    'sdl' => 350,
    'sdl_min_employees' => 10,
    'heslb' => 1500,
    'heslb_base' => 'basic', // basic or gross
    // Multiples of the ordinary hourly rate: 15000 is 1.5 times.
    'overtime_normal' => 15000,
    'overtime_rest_day' => 20000,
    'overtime_night' => 15750,
    'hours_per_month' => 195,
];
