<?php

namespace App\Service\Traits\Dtos;

/**
 * The parts of an AWS SigV4 presigned URL that say when and where it was signed, without the access key id or the
 * signature: enough to tell an expired URL from one signed by the wrong credentials.
 */
readonly class PresignedUrlSigning
{
    public function __construct(
        public ?string $signedAt,
        public ?int    $expiresSeconds,
        public bool    $hasSecurityToken,
        public ?string $scopeDate,
        public ?string $scopeRegion,
    ) {
    }

    /**
     * Null when the URL carries no SigV4 query parameters at all.
     */
    public static function fromUrl(string $url): ?self
    {
        $query = parse_url($url, PHP_URL_QUERY);
        if (!is_string($query) || $query === '') {
            return null;
        }

        parse_str($query, $parameters);

        $signedAt         = self::stringParameter($parameters, 'X-Amz-Date');
        $expires          = self::stringParameter($parameters, 'X-Amz-Expires');
        $hasSecurityToken = self::stringParameter($parameters, 'X-Amz-Security-Token') !== null;
        $credential       = self::stringParameter($parameters, 'X-Amz-Credential');

        if ($signedAt === null && $expires === null && !$hasSecurityToken && $credential === null) {
            return null;
        }

        // <access key id>/<yyyymmdd>/<region>/<service>/aws4_request; the access key id is dropped here.
        $scope = $credential === null ? [] : explode('/', $credential);

        return new self(
            signedAt:         $signedAt !== null && preg_match('/^\d{8}T\d{6}Z$/', $signedAt) === 1 ? $signedAt : null,
            expiresSeconds:   $expires !== null && ctype_digit($expires) ? (int)$expires : null,
            hasSecurityToken: $hasSecurityToken,
            scopeDate:        isset($scope[1]) && preg_match('/^\d{8}$/', $scope[1]) === 1 ? $scope[1] : null,
            scopeRegion:      isset($scope[2]) && preg_match('/^[a-z0-9-]{1,32}$/', $scope[2]) === 1 ? $scope[2] : null,
        );
    }

    /**
     * @param array<array-key, mixed> $parameters
     */
    private static function stringParameter(array $parameters, string $name): ?string
    {
        $value = $parameters[$name] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
