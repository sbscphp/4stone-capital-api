<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Website calculators
    |--------------------------------------------------------------------------
    | Upper limits of what visitors may enter; amounts are in kobo. `disclaimer` is the default of
    | the `calculator_disclaimer` system setting, which staff change in the back office.
    */

    'currency' => 'NGN',
    'max_amount' => 1_000_000_000_000,
    'max_annual_rate' => 100,
    'max_years' => 40,
    'max_term_months' => 480,

    'disclaimer' => 'This is a projection, not a guarantee. Actual returns and repayments may differ.',

];
