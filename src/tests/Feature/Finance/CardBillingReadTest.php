<?php

use App\Finance\CardBillingService;

it('returns the pending rule and the next change date', function () {
    freezeGuayaquil('2026-11-05 09:00');
    $card = makeCard('Visa', '0', 20, 10);
    $billing = app(CardBillingService::class);

    expect($billing->pendingRule($card))->toBeNull()
        ->and($billing->nextChangeEffectiveFrom()->toDateString())->toBe('2026-12-01');

    $billing->scheduleChange($card, 25, 15, 5);

    expect($billing->pendingRule($card)->effective_from->toDateString())->toBe('2026-12-01')
        ->and($billing->pendingRule($card, '2026-12-01'))->toBeNull();
});
