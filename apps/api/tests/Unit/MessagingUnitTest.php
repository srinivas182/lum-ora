<?php

use App\Domain\Identity\OtpService;
use App\Support\AwsSigV4;
use App\Support\PhoneNumber;
use Illuminate\Support\Carbon;

it('normalises South African and international numbers to E.164', function (string $input, ?string $expected) {
    expect(PhoneNumber::normalise($input))->toBe($expected);
})->with([
    ['082 123 4567', '+27821234567'],
    ['0821234567', '+27821234567'],
    ['+27 82 123 4567', '+27821234567'],
    ['27821234567', '+27821234567'],
    ['0027821234567', '+27821234567'],
    ['(082) 123-4567', '+27821234567'],
    ['+447700900123', '+447700900123'],
    ['082 123', null],
    ['+27091234567', null],
    ['hello', null],
    ['', null],
]);

it('masks numbers and emails', function () {
    expect(PhoneNumber::mask('+27821234567'))->toBe('+27 82 ••• 4567')
        ->and(PhoneNumber::mask('+447700900123'))->toBe('+447 ••• 0123')
        ->and(PhoneNumber::maskEmail('thabo@example.co.za'))->toBe('th•••@example.co.za');
});

it('normalises destinations for codes', function () {
    expect(OtpService::normaliseDestination(' Nomsa@Example.CO.ZA '))->toBe('nomsa@example.co.za')
        ->and(OtpService::normaliseDestination('082 123 4567'))->toBe('+27821234567')
        ->and(OtpService::normaliseDestination('not-an-email@'))->toBeNull();
});

it('signs requests exactly like the AWS Signature V4 test suite (get-vanilla)', function () {
    $headers = (new AwsSigV4)->sign(
        'GET', 'https://example.amazonaws.com/', 'us-east-1', 'service',
        'AKIDEXAMPLE', 'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY', '', [],
        Carbon::parse('2015-08-30T12:36:00Z'),
    );

    expect($headers['X-Amz-Date'])->toBe('20150830T123600Z')
        ->and($headers['Authorization'])->toBe('AWS4-HMAC-SHA256 Credential=AKIDEXAMPLE/20150830/us-east-1/service/aws4_request, SignedHeaders=host;x-amz-date, Signature=5fa00fa31553b73ebf1942676e86291e8372ff2a2260956d9b8aae1d763fbf31');
});
