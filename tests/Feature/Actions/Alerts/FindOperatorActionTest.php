<?php

declare(strict_types=1);

use App\Actions\Alerts\FindOperatorAction;

it('takes only an address for the operator', function (?string $setting, ?string $address, bool $isMistyped): void {
    config(['laradar.operator_email' => $setting]);

    expect(app(FindOperatorAction::class)())->toBe($address)
        ->and(app(FindOperatorAction::class)->isMistyped())->toBe($isMistyped);
})->with([
    'an address' => ['ops@example.com', 'ops@example.com', false],
    'spaces around it' => [' ops@example.com ', 'ops@example.com', false],
    'nothing' => ['', null, false],
    'not set' => [null, null, false],
    'two of them' => ['ops@example.com, dev@example.com', null, true],
    'a name' => ['ops', null, true],
]);
