<?php

namespace App\Service\Traits;

use App\Service\Traits\Dtos\CurlDownloadResult;
use App\Service\Traits\Dtos\PresignedUrlSigning;
use Illuminate\Support\Carbon;
use RuntimeException;

trait Curl
{
    /**
     * @param array<int, mixed> $options
     */
    public function curlGet(string $url, array $options = []): string
    {
        $body = $this->curlGetResponse($url, $options)['body'];
        if ($body === false) {
            throw new RuntimeException(sprintf('Unable to fetch %s', $url));
        }

        return $body;
    }

    public function curlSaveToFile(string $url, string $filePath): bool
    {
        return $this->curlDownloadToFile($url, $filePath)->succeeded;
    }

    /**
     * Download $url to $filePath, keeping the transport outcome so a failure can be told apart from another.
     */
    public function curlDownloadToFile(string $url, string $filePath): CurlDownloadResult
    {
        $requestedAt = Carbon::now('UTC')->format('Y-m-d\\TH:i:s.v\\Z');
        $response    = $this->curlGetResponse($url);

        $isHttpSuccess = $response['httpCode'] >= 200 && $response['httpCode'] < 300;

        // A failed HTTP request still has a body - S3, for example, answers an expired or denied presigned URL
        // with an XML `Error` document. Saving that body would hand a bogus file to whatever consumes it, so
        // treat any error response as a download failure instead (see #3789).
        $succeeded = $response['body'] !== false && $response['errorNumber'] === CURLE_OK
            && $isHttpSuccess
            && file_put_contents($filePath, $response['body']) !== false;

        $s3Error = !$isHttpSuccess && is_string($response['body'])
            ? $this->parseS3Error(substr($response['body'], 0, 1024))
            : ['code' => null, 'message' => null];

        return new CurlDownloadResult(
            succeeded:       $succeeded,
            httpCode:        $response['httpCode'],
            errorNumber:     $response['errorNumber'],
            errorMessage:    $response['errorMessage'],
            durationSeconds: $response['durationSeconds'],
            s3ErrorCode:     $s3Error['code'],
            s3ErrorMessage:  $s3Error['message'],
            urlSigning:      $succeeded ? null : PresignedUrlSigning::fromUrl($url),
            requestedAt:     $requestedAt,
        );
    }

    /**
     * @param array<string, mixed>  $postBody
     * @param array<string, string> $headers
     */
    public function curlPost(string $url, array $postBody = [], array $headers = []): string
    {
        // https://stackoverflow.com/questions/51747829/how-to-send-a-embedded-webhook-using-php-discord
        if ($url === '') {
            throw new RuntimeException('Unable to POST to an empty URL');
        }

        $ch = curl_init();

        $combinedHeaders = [];
        foreach ($headers as $key => $value) {
            $combinedHeaders[] = sprintf('%s: %s', $key, $value);
        }

        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            // Found no way to disable this behaviour from json_encode
            CURLOPT_POSTFIELDS => str_replace('\\\\n', '\\n', json_encode($postBody, JSON_THROW_ON_ERROR)),
            CURLOPT_HTTPHEADER => array_merge([
                'Content-Type: application/json',
            ], $combinedHeaders),
        ]);

        try {
            $response = curl_exec($ch);
        } finally {
            curl_close($ch);
        }

        return is_string($response) ? $response : '';
    }

    /**
     * Perform the GET and report the transport outcome alongside the body.
     *
     * Note `httpCode` is 0 for non-HTTP protocols, and when the request never got a response at all, so callers
     * should judge failure on `errorNumber` first.
     *
     * @param  array<int, mixed>                                                                                        $options
     * @return array{body: string|false, httpCode: int, errorNumber: int, errorMessage: string, durationSeconds: float}
     */
    protected function curlGetResponse(string $url, array $options = []): array
    {
        $ch = curl_init();

        curl_setopt_array($ch, $options + [
            CURLOPT_RETURNTRANSFER => true,
            // return web page
            CURLOPT_HEADER => false,
            // don't return headers
            CURLOPT_FOLLOWLOCATION => true,
            // follow redirects
            CURLOPT_MAXREDIRS => 10,
            // stop after 10 redirects
            CURLOPT_ENCODING => '',
            // handle compressed
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36',
            // name of client
            CURLOPT_AUTOREFERER => true,
            // set referrer on redirect
            CURLOPT_CONNECTTIMEOUT => 120,
            // time-out on connect
            CURLOPT_TIMEOUT => 120,
            // time-out on response
            CURLOPT_URL => $url,
        ]);

        try {
            $response        = curl_exec($ch);
            $response        = is_string($response) ? $response : false;
            $httpCode        = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $errorNumber     = curl_errno($ch);
            $errorMessage    = curl_error($ch);
            $durationSeconds = (float)curl_getinfo($ch, CURLINFO_TOTAL_TIME);
        } finally {
            curl_close($ch);
        }

        return [
            'body'            => $response,
            'httpCode'        => $httpCode,
            'errorNumber'     => $errorNumber,
            'errorMessage'    => $errorMessage,
            'durationSeconds' => $durationSeconds,
        ];
    }

    /**
     * Only `Code` and `Message` are kept: depending on the code, S3's error document also quotes the access key id
     * (`AWSAccessKeyId`), the string to sign and the signature provided.
     *
     * @return array{code: string|null, message: string|null}
     */
    private function parseS3Error(string $body): array
    {
        if (!str_contains($body, '<Error>')) {
            return ['code' => null, 'message' => null];
        }

        $code    = preg_match('/<Code>([A-Za-z0-9.]{1,64})<\/Code>/', $body, $codeMatch) === 1 ? $codeMatch[1] : null;
        $message = preg_match('/<Message>([^<]{1,512})<\/Message>/', $body, $messageMatch) === 1
            ? html_entity_decode($messageMatch[1], ENT_QUOTES | ENT_XML1)
            : null;

        return ['code' => $code, 'message' => $message];
    }
}
