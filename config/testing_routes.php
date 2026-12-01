<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Testing-only Routes Gate
    |--------------------------------------------------------------------------
    |
    | Whether the `/testing/*` routes exist (T4). They provide data setup
    | for PHPUnit feature tests and the Cypress E2E suite — completing the
    | agent config without the onboarding chat and seeding database
    | notifications. Local dev and phpunit.xml set TESTING_ROUTES=true;
    | production-oriented environments keep it off and every testing URL
    | answers 404.
    |
    */

    'enabled' => env('TESTING_ROUTES', false),

];
