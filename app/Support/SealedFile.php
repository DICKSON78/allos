<?php

namespace App\Support;

use RuntimeException;

/** Files that only open with a password. Each part is checked, so a damaged or changed file is refused. */
class SealedFile
{
    private const MARK = 'ALLOSBK1';

    private const PART = 1 << 20;

    public static function seal(string $from, string $to, #[\SensitiveParameter] string $password): void
    {
        $salt = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push(self::key($password, $salt));
        $in = fopen($from, 'rb') ?: throw new RuntimeException("Cannot read {$from}.");
        $out = fopen($to, 'wb') ?: throw new RuntimeException("Cannot write {$to}.");
        self::write($out, self::MARK.$salt.$header);

        do {
            $part = (string) stream_get_contents($in, self::PART);
            $last = feof($in) || strlen($part) < self::PART;
            self::write($out, sodium_crypto_secretstream_xchacha20poly1305_push($state, $part, '', $last ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : 0));
        } while (! $last);

        fclose($in);
        fclose($out);
        chmod($to, 0600);
    }

    public static function open(string $from, string $to, #[\SensitiveParameter] string $password): void
    {
        $in = fopen($from, 'rb') ?: throw new RuntimeException("Cannot read {$from}.");

        if (fread($in, 8) !== self::MARK) {
            throw new RuntimeException('This file is not a backup of the office.');
        }

        $salt = (string) stream_get_contents($in, SODIUM_CRYPTO_PWHASH_SALTBYTES);
        $header = (string) stream_get_contents($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, self::key($password, $salt));
        $out = fopen($to, 'wb') ?: throw new RuntimeException("Cannot write {$to}.");
        chmod($to, 0600);

        do {
            $read = sodium_crypto_secretstream_xchacha20poly1305_pull($state, (string) stream_get_contents($in, self::PART + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES));

            if ($read === false) {
                fclose($out);
                unlink($to);

                throw new RuntimeException('The password is wrong, or the file is damaged.');
            }

            self::write($out, $read[0]);
        } while ($read[1] !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);

        fclose($in);
        fclose($out);
    }

    private static function key(#[\SensitiveParameter] string $password, string $salt): string
    {
        return sodium_crypto_pwhash(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES, $password, $salt, SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE, SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE);
    }

    /** @param resource $to */
    private static function write($to, string $bytes): void
    {
        if (fwrite($to, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('The disk is full.');
        }
    }
}
