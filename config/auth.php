<?php

use App\Models\Admin;
use App\Models\Customer;

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option defines the default authentication "guard" and password
    | reset "broker" for your application. You may change these values
    | as required, but they're a perfect start for most applications.
    |
    */

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'customer'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'customers'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Next, you may define every authentication guard for your application.
    | Of course, a great default configuration has been defined for you
    | which utilizes session storage plus the Eloquent user provider.
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | Supported: "session"
    |
    */

    // API requests authenticate with Sanctum tokens (`auth:sanctum`), which resolve to an Admin or
    // a Customer. These two guards exist so spatie/laravel-permission and the password brokers can
    // map each model to its provider; routes never use them directly.
    'guards' => [
        'admin' => [
            'driver' => 'session',
            'provider' => 'admins',
        ],

        'customer' => [
            'driver' => 'session',
            'provider' => 'customers',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | If you have multiple user tables or models you may configure multiple
    | providers to represent the model / table. These providers may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    'providers' => [
        'admins' => [
            'driver' => 'eloquent',
            'model' => Admin::class,
        ],

        'customers' => [
            'driver' => 'eloquent',
            'model' => Customer::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | These configuration options specify the behavior of Laravel's password
    | reset functionality, including the table utilized for token storage
    | and the user provider that is invoked to actually retrieve users.
    |
    | The expiry time is the number of minutes that each reset token will be
    | considered valid. This security feature keeps tokens short-lived so
    | they have less time to be guessed. You may change this as needed.
    |
    | The throttle setting is the number of seconds a user must wait before
    | generating more password reset tokens. This prevents the user from
    | quickly generating a very large amount of password reset tokens.
    |
    */

    'passwords' => [
        'admins' => [
            'provider' => 'admins',
            'table' => 'admin_password_reset_tokens',
            'expire' => 30,
            'throttle' => 60,
        ],

        'customers' => [
            'provider' => 'customers',
            'table' => 'customer_password_reset_tokens',
            'expire' => 30,
            'throttle' => 60,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    |
    | Here you may define the number of seconds before a password confirmation
    | window expires and users are asked to re-enter their password via the
    | confirmation screen. By default, the timeout lasts for three hours.
    |
    */

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

    /*
    |--------------------------------------------------------------------------
    | API Tokens
    |--------------------------------------------------------------------------
    |
    | Minutes a sign-in token lives, and minutes it may go unused before it stops
    | working (null: no idle limit). Keyed by UserTypeEnum. See spec §8.2.
    |
    */

    'tokens' => [
        'admin' => [
            'lifetime' => (int) env('AUTH_ADMIN_TOKEN_LIFETIME', 480),
            'idle' => (int) env('AUTH_ADMIN_TOKEN_IDLE', 15),
        ],

        'customer' => [
            'lifetime' => (int) env('AUTH_CUSTOMER_TOKEN_LIFETIME', 120),
            'idle' => null,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Multi-factor Authentication
    |--------------------------------------------------------------------------
    |
    | Keyed by UserTypeEnum. Only the default: staff change it in the system
    | settings (SystemSettingEnum), and the saved value wins. When `always_on` is true, every sign-in of that user
    | type needs a code and nobody can turn it off. When false, each user decides
    | in their own settings.
    |
    */

    'mfa' => [
        'admin' => [
            'always_on' => (bool) env('AUTH_ADMIN_MFA_ALWAYS_ON', true),
        ],

        'customer' => [
            'always_on' => (bool) env('AUTH_CUSTOMER_MFA_ALWAYS_ON', true),
        ],

        // Minutes a user has to finish the MFA step after entering their password.
        'pending_lifetime' => 15,
    ],

    /*
    |--------------------------------------------------------------------------
    | One-time Codes
    |--------------------------------------------------------------------------
    |
    | Minutes a code is valid, wrong guesses allowed per code, and seconds to wait
    | before another code can be sent.
    |
    */

    'otp' => [
        'expire' => 10,
        'max_attempts' => 5,
        'resend_seconds' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Staff Invitations
    |--------------------------------------------------------------------------
    |
    | Hours an invited staff member has to set their password, and seconds to wait
    | before the invitation can be sent again.
    |
    */

    'invitations' => [
        'expire_hours' => 72,
        'resend_seconds' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Sign-in Lockout
    |--------------------------------------------------------------------------
    |
    | Failed sign-ins (wrong passwords and wrong MFA codes together) allowed for one email within the window, in minutes. Once
    | reached, sign-in is refused until the window that began with the first
    | failure ends, or the password is reset.
    |
    */

    'lockout' => [
        'max_attempts' => 5,
        'minutes' => 15,
    ],

    /*
    |--------------------------------------------------------------------------
    | Timebox Duration
    |--------------------------------------------------------------------------
    |
    | Minimum microseconds a failed sign-in or a reset request takes, so response
    | time does not reveal whether an account exists. Must stay longer than one
    | password hash at the configured BCRYPT_ROUNDS.
    |
    */

    'timebox_duration' => 600000,

];
