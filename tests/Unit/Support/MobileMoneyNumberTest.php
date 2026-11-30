<?php

use App\Support\MobileMoneyNumber;

it("normalises mobile money numbers to Redstone's shape", function (string $input, ?string $expected) {
    expect(MobileMoneyNumber::normalise($input, 'ZM'))->toBe($expected);
})->with([
    'local' => ['0971234567', '260971234567'],
    'local with spaces' => ['097 123 4567', '260971234567'],
    'international with a plus' => ['+260 97 123 4567', '260971234567'],
    'international bare' => ['260971234567', '260971234567'],
    'without the trunk zero' => ['971234567', '260971234567'],
    'a digit short' => ['26097123456', null],
    'a digit over' => ['09712345678', null],
    'another country' => ['233241234567', null],
    'letters' => ['call me', null],
    'empty' => ['', null],
]);

it('uses the dialling code of the configured country', function () {
    expect(MobileMoneyNumber::normalise('0241234567', 'GH'))->toBe('233241234567');
});

it('reads a number back the way the customer typed it', function () {
    expect(MobileMoneyNumber::local('260971234567'))->toBe('0971234567')
        ->and(MobileMoneyNumber::local('447700900123'))->toBe('447700900123');
});
