<?php

namespace Tests\Support;

use Illuminate\Mail\Transport\ResendTransport;
use Illuminate\Support\Facades\Mail;
use Resend\Client;
use Resend\Contracts\Transporter;
use Resend\Exceptions\ErrorException;
use Resend\ValueObjects\ApiKey;
use Resend\ValueObjects\Transporter\BaseUri;
use Resend\ValueObjects\Transporter\Headers;
use Resend\ValueObjects\Transporter\Payload;
use RuntimeException;

/**
 * A stand-in for the Resend HTTP transporter. Laravel's real ResendTransport and
 * the real Resend SDK client run on top of it, so a test exercises the production
 * mail path without any network call.
 */
class FakeResendTransporter implements Transporter
{
    /**
     * An obviously fake key; never a real Resend key.
     */
    public const string API_KEY = 're_test_fake_key_do_not_use';

    /**
     * Decoded request bodies of every email the fake accepted.
     *
     * @var list<array<string, mixed>>
     */
    protected array $sentEmails = [];

    protected int $requestCount = 0;

    protected int $failuresRemaining = 0;

    /**
     * @var array{message: string, name: string, statusCode: int}
     */
    protected array $failure = ['message' => '', 'name' => '', 'statusCode' => 0];

    /**
     * Route the application's resend mailer through a new fake and make it the default mailer.
     */
    public static function install(): self
    {
        $fake = new self;

        config([
            'mail.default' => 'resend',
            'services.resend.key' => self::API_KEY,
        ]);

        Mail::purge('resend');
        Mail::extend('resend', fn (): ResendTransport => new ResendTransport(new Client($fake)));

        return $fake;
    }

    /**
     * Make the next requests fail the way the Resend API reports an error.
     */
    public function failNext(int $times, string $errorType = 'application_error', int $status = 500, string $message = 'Simulated provider failure.'): self
    {
        $this->failuresRemaining = $times;
        $this->failure = ['message' => $message, 'name' => $errorType, 'statusCode' => $status];

        return $this;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function request(Payload $payload): array
    {
        $this->requestCount++;

        if ($this->failuresRemaining > 0) {
            $this->failuresRemaining--;

            throw new ErrorException($this->failure);
        }

        $body = (string) $payload
            ->toRequest(BaseUri::from('api.resend.com'), Headers::withAuthorization(ApiKey::from(self::API_KEY)))
            ->getBody();

        /** @var array<string, mixed> $email */
        $email = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        $this->sentEmails[] = $email;

        return ['id' => 'fake-email-'.count($this->sentEmails)];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function sentEmails(): array
    {
        return $this->sentEmails;
    }

    /**
     * The number of API requests made, successful or not.
     */
    public function requestCount(): int
    {
        return $this->requestCount;
    }

    /**
     * The verification link from the most recent accepted email, decoded from its body.
     */
    public function sentVerificationUrl(): string
    {
        $email = end($this->sentEmails);

        if ($email === false) {
            throw new RuntimeException('No email was sent through the fake Resend transporter.');
        }

        $body = is_string($email['text'] ?? null) && $email['text'] !== ''
            ? $email['text']
            : html_entity_decode((string) ($email['html'] ?? ''));

        if (preg_match('~https?://[^\s"<>\]\)]+/email/verify/[^\s"<>\]\)]+~', $body, $matches) !== 1) {
            throw new RuntimeException('The sent email does not contain a verification link.');
        }

        return $matches[0];
    }
}
