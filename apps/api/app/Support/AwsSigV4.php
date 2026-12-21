<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * AWS Signature Version 4 for simple JSON requests (used for Amazon SES v2),
 * so Lumora does not need the full AWS SDK for one API.
 *
 * @see https://docs.aws.amazon.com/IAM/latest/UserGuide/reference_sigv.html
 */
final class AwsSigV4
{
    /**
     * Returns the headers to add to the request (Host, X-Amz-Date, Authorization and the extra headers).
     *
     * @param  array<string, string>  $headers
     * @return array<string, string>
     */
    public function sign(string $method, string $url, string $region, string $service, string $accessKey, string $secretKey, string $body, array $headers = [], ?Carbon $now = null): array
    {
        $now = ($now ?? Carbon::now())->utc();
        $amzDate = $now->format('Ymd\THis\Z');
        $date = $now->format('Ymd');

        $parts = parse_url($url);
        $host = (string) ($parts['host'] ?? '');
        $path = (string) ($parts['path'] ?? '/');
        $query = (string) ($parts['query'] ?? '');

        $all = ['host' => $host, 'x-amz-date' => $amzDate];
        foreach ($headers as $name => $value) {
            $all[strtolower($name)] = trim($value);
        }
        ksort($all);

        $canonicalHeaders = '';
        foreach ($all as $name => $value) {
            $canonicalHeaders .= "{$name}:{$value}\n";
        }
        $signedHeaders = implode(';', array_keys($all));

        $canonicalPath = implode('/', array_map('rawurlencode', explode('/', $path)));
        $canonicalQuery = $this->canonicalQuery($query);

        $canonicalRequest = implode("\n", [$method, $canonicalPath, $canonicalQuery, $canonicalHeaders, $signedHeaders, hash('sha256', $body)]);
        $scope = "{$date}/{$region}/{$service}/aws4_request";
        $stringToSign = implode("\n", ['AWS4-HMAC-SHA256', $amzDate, $scope, hash('sha256', $canonicalRequest)]);

        $key = hash_hmac('sha256', $date, 'AWS4'.$secretKey, true);
        $key = hash_hmac('sha256', $region, $key, true);
        $key = hash_hmac('sha256', $service, $key, true);
        $key = hash_hmac('sha256', 'aws4_request', $key, true);
        $signature = hash_hmac('sha256', $stringToSign, $key);

        $result = ['X-Amz-Date' => $amzDate];
        foreach ($headers as $name => $value) {
            $result[$name] = $value;
        }
        $result['Authorization'] = "AWS4-HMAC-SHA256 Credential={$accessKey}/{$scope}, SignedHeaders={$signedHeaders}, Signature={$signature}";

        return $result;
    }

    /**
     * A pre-signed GET URL (query-string SigV4) so a browser or the app can play a
     * private object for a short time without Lumora proxying the bytes.
     */
    public function presign(string $url, string $region, string $service, string $accessKey, string $secretKey, int $seconds = 3600, ?Carbon $now = null): string
    {
        $now = ($now ?? Carbon::now())->utc();
        $amzDate = $now->format('Ymd\THis\Z');
        $date = $now->format('Ymd');
        $parts = parse_url($url);
        $host = (string) ($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '');
        $path = (string) ($parts['path'] ?? '/');
        $scope = "{$date}/{$region}/{$service}/aws4_request";
        $params = ['X-Amz-Algorithm' => 'AWS4-HMAC-SHA256', 'X-Amz-Credential' => "{$accessKey}/{$scope}", 'X-Amz-Date' => $amzDate, 'X-Amz-Expires' => (string) $seconds, 'X-Amz-SignedHeaders' => 'host'];
        ksort($params);
        $query = implode('&', array_map(fn (string $k, string $v): string => rawurlencode($k).'='.rawurlencode($v), array_keys($params), $params));
        $canonicalPath = implode('/', array_map('rawurlencode', explode('/', $path)));
        $canonicalRequest = implode("\n", ['GET', $canonicalPath, $query, "host:{$host}\n", 'host', 'UNSIGNED-PAYLOAD']);
        $stringToSign = implode("\n", ['AWS4-HMAC-SHA256', $amzDate, $scope, hash('sha256', $canonicalRequest)]);
        $key = hash_hmac('sha256', $date, 'AWS4'.$secretKey, true);
        $key = hash_hmac('sha256', $region, $key, true);
        $key = hash_hmac('sha256', $service, $key, true);
        $key = hash_hmac('sha256', 'aws4_request', $key, true);

        return (string) ($parts['scheme'] ?? 'https').'://'.$host.$canonicalPath.'?'.$query.'&X-Amz-Signature='.hash_hmac('sha256', $stringToSign, $key);
    }

    private function canonicalQuery(string $query): string
    {
        if ($query === '') {
            return '';
        }

        parse_str($query, $params);
        ksort($params);
        $pairs = [];
        foreach ($params as $key => $value) {
            $pairs[] = rawurlencode((string) $key).'='.rawurlencode(is_scalar($value) ? (string) $value : '');
        }

        return implode('&', $pairs);
    }
}
