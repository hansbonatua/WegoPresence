<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Annual Leave Quota
    |--------------------------------------------------------------------------
    |
    | Default yearly entitlement, in working days, used when a balance row
    | is created without an explicit annual quota.
    |
    */

    'annual_quota' => 12,

    /*
    |--------------------------------------------------------------------------
    | Carry Over Expiry
    |--------------------------------------------------------------------------
    |
    | The carried-over balance expires on this month and day. From that
    | date the annual quota becomes the main balance.
    |
    */

    'expiry_month' => 6,

    'expiry_day' => 30,

];
