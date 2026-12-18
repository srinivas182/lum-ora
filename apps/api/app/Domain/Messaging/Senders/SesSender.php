<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Senders;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Messaging\OutboundMessage;
use App\Domain\Messaging\SendResult;
use App\Support\AwsSigV4;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;

/** Amazon SES v2 API, signed with AWS Signature Version 4 (no AWS SDK needed). */
final class SesSender extends ProviderSender
{
    public function __construct(HttpFactory $http, private readonly AwsSigV4 $signer)
    {
        parent::__construct($http);
    }

    public function send(OutboundMessage $message, array $credentials): SendResult
    {
        $body = (string) json_encode([
            'FromEmailAddress' => $this->value($credentials, 'from_address'),
            'Destination' => ['ToAddresses' => [$message->to]],
            'Content' => ['Simple' => [
                'Subject' => ['Data' => $message->subject ?? 'Lumora', 'Charset' => 'UTF-8'],
                'Body' => ['Text' => ['Data' => $message->text, 'Charset' => 'UTF-8']],
            ]],
        ]);

        $response = $this->signed($credentials, 'POST', '/v2/email/outbound-emails', $body);

        if ($response->failed()) {
            return SendResult::failed($this->errorFrom($response));
        }

        return SendResult::sent($response->json('MessageId'));
    }

    protected function checkCredentials(array $credentials): ConnectionTestResult
    {
        $response = $this->signed($credentials, 'GET', '/v2/email/account', '');

        if ($response->failed()) {
            return ConnectionTestResult::fail('Amazon SES rejected the keys: '.$this->errorFrom($response));
        }

        $sandbox = $response->json('ProductionAccessEnabled') === false ? ' The account is still in the SES sandbox.' : '';

        return ConnectionTestResult::ok('Connected to Amazon SES in '.$this->value($credentials, 'region', 'af-south-1').'.'.$sandbox);
    }

    /** @param  array<string, mixed>  $credentials */
    private function signed(array $credentials, string $method, string $path, string $body): Response
    {
        $region = $this->value($credentials, 'region', 'af-south-1');
        $url = "https://email.{$region}.amazonaws.com{$path}";
        $headers = $this->signer->sign($method, $url, $region, 'ses', $this->value($credentials, 'key'), $this->value($credentials, 'secret'), $body, ['content-type' => 'application/json']);

        $request = $this->client()->withHeaders($headers);

        return $method === 'GET' ? $request->get($url) : $request->withBody($body, 'application/json')->post($url);
    }
}
