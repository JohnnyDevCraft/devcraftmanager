<?php

use Illuminate\Mail\Transport\ResendTransport;
use Illuminate\Support\Facades\Mail;

test('the resend mailer resolves to the native resend transport', function () {
    config([
        'mail.default' => 'resend',
        'services.resend.key' => 're_test_fake_key_do_not_use',
    ]);

    expect(Mail::mailer('resend')->getSymfonyTransport())->toBeInstanceOf(ResendTransport::class);
});
