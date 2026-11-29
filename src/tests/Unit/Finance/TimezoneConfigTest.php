<?php

use App\Finance\FinanceClock;
use Tests\TestCase;

uses(TestCase::class);

it('configures the application timezone as the FinanceClock timezone', function () {
    expect(config('app.timezone'))->toBe(FinanceClock::TIMEZONE);
});
