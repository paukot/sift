<?php

namespace App\Modules\Operations\Infrastructure\Backup;

use RuntimeException;

/**
 * Encrypts a file with libsodium's authenticated secret stream, in chunks, so
 * a large dump never sits in memory. A changed, truncated or wrong-key file
 * fails to decrypt instead of yielding partial data.
 */
final class SecretStreamCipher
{
    private const CHUNK = 65536;

    public function encrypt(string $from, string $to, string $key): void
    {
        $in = $this->open($from, 'rb');
        $out = $this->open($to, 'wb');
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($this->key($key));
        fwrite($out, $header);

        do {
            $chunk = (string) fread($in, self::CHUNK);
            $tag = feof($in)
                ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
                : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
            fwrite($out, sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, '', $tag));
        } while (! feof($in));

        fclose($in);
        fclose($out);
    }

    public function decrypt(string $from, string $to, string $key): void
    {
        $in = $this->open($from, 'rb');
        $header = (string) fread($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);

        if (strlen($header) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES) {
            throw new RuntimeException('The file is too short to be a backup.');
        }

        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $this->key($key));
        $out = $this->open($to, 'wb');
        $final = false;

        while (! $final && ($chunk = (string) fread($in, self::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES)) !== '') {
            $result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $chunk);

            if ($result === false) {
                throw new RuntimeException('The backup cannot be decrypted: wrong key or damaged file.');
            }

            [$plain, $tag] = $result;
            fwrite($out, $plain);
            $final = $tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
        }

        fclose($in);
        fclose($out);

        if (! $final) {
            throw new RuntimeException('The backup is truncated.');
        }
    }

    private function key(string $encoded): string
    {
        $key = base64_decode(str_starts_with($encoded, 'base64:') ? substr($encoded, 7) : $encoded, true);

        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('SIFT_BACKUP_KEY must be 32 random bytes, base64 encoded.');
        }

        return $key;
    }

    /**
     * @return resource
     */
    private function open(string $path, string $mode)
    {
        $handle = fopen($path, $mode);

        if ($handle === false) {
            throw new RuntimeException("Cannot open {$path}.");
        }

        return $handle;
    }
}
