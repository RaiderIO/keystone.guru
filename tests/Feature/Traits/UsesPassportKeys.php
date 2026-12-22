<?php

namespace Tests\Feature\Traits;

use App\Models\Laratrust\Role;
use App\Models\User;
use Laravel\Passport\Passport;
use RuntimeException;
use Tests\TestCase;

/**
 * Issuing or validating a real OAuth token needs Passport's signing key pair, which is never committed and does not
 * exist on CI. This generates one per test process into a temporary directory and points Passport at it, so parallel
 * workers never overwrite each other's keys.
 *
 * @mixin TestCase
 */
trait UsesPassportKeys
{
    private static ?string $passportKeyPath = null;

    protected function usePassportKeys(): void
    {
        if (self::$passportKeyPath === null) {
            $path = sprintf('%s/passport-keys-%d', sys_get_temp_dir(), getmypid());
            if (!is_dir($path)) {
                mkdir($path, 0700, true);
            }

            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            if ($key === false) {
                throw new RuntimeException('Could not generate a Passport key pair.');
            }
            openssl_pkey_export($key, $privateKey);
            $keyDetails = openssl_pkey_get_details($key);
            if ($keyDetails === false) {
                throw new RuntimeException('Could not read the generated Passport public key.');
            }
            file_put_contents(sprintf('%s/oauth-private.key', $path), $privateKey);
            file_put_contents(sprintf('%s/oauth-public.key', $path), $keyDetails['key']);
            chmod(sprintf('%s/oauth-private.key', $path), 0600);
            chmod(sprintf('%s/oauth-public.key', $path), 0600);

            self::$passportKeyPath = $path;
        }

        Passport::loadKeysFrom(self::$passportKeyPath);
    }

    /**
     * A token the user got while still an admin: it keeps its scopes when the role goes, so only the role gate can
     * refuse it.
     *
     * @param array<int, string> $scopes
     */
    protected function createTokenAsFormerAdmin(User $user, array $scopes): string
    {
        $adminRole = Role::query()->where('name', Role::ROLE_ADMIN)->firstOrFail();

        $user->addRole($adminRole);

        try {
            return $user->createToken('test', $scopes)->accessToken;
        } finally {
            $user->removeRole($adminRole);
        }
    }
}
