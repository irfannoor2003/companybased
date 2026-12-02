<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Package Expiry Reminders
    |--------------------------------------------------------------------------
    |
    | The default recipient for the package-expiry notice. The Super Admin role
    | user is always used when present, falling back to this address.
    |
    */

    'reminder_email' => env('SUBSCRIPTION_REMINDER_EMAIL', 'techby79@gmail.com'),

];
