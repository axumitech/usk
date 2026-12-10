<?php

namespace App\Support;

use RuntimeException;

/**
 * Chiffrement des sauvegardes par clé publique (lot D), avec libsodium uniquement.
 * Le serveur ne détient que la clé publique : il peut chiffrer, jamais relire. La clé secrète reste hors ligne.
 *
 * Format : « USKBK1 » | longueur (4 octets) | clé de session scellée (crypto_box_seal) | en-tête secretstream |
 * blocs XChaCha20-Poly1305 de 1 Mio. Le dernier bloc porte l'étiquette FINAL : une troncature est détectée.
 */
final class BackupVault
{
    private const MAGIC = 'USKBK1';

    private const CHUNK = 1048576;

    /** @return array{public: string, secret: string} clés encodées en base64 */
    public static function keypair(): array
    {
        $pair = sodium_crypto_box_keypair();

        return ['public' => base64_encode(sodium_crypto_box_publickey($pair)), 'secret' => base64_encode($pair)];
    }

    public static function encrypt(string $source, string $target, string $publicKey): void
    {
        $public = self::decodeKey($publicKey, SODIUM_CRYPTO_BOX_PUBLICKEYBYTES, 'publique');
        $key = sodium_crypto_secretstream_xchacha20poly1305_keygen();
        $sealed = sodium_crypto_box_seal($key, $public);
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        sodium_memzero($key);

        $in = self::open($source, 'rb');
        $out = self::open($target, 'xb');
        try {
            fwrite($out, self::MAGIC.pack('N', strlen($sealed)).$sealed.$header);
            $chunk = fread($in, self::CHUNK);
            do {
                $next = fread($in, self::CHUNK);
                $final = $next === '' || $next === false;
                fwrite($out, sodium_crypto_secretstream_xchacha20poly1305_push($state, (string) $chunk, '',
                    $final ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE));
                $chunk = $next;
            } while (! $final);
        } finally {
            fclose($in);
            fclose($out);
        }
        chmod($target, 0600);
    }

    public static function decrypt(string $source, string $target, string $secretKey): void
    {
        $pair = self::decodeKey($secretKey, SODIUM_CRYPTO_BOX_KEYPAIRBYTES, 'secrète');
        $in = self::open($source, 'rb');
        $out = self::open($target, 'xb');
        $complete = false;
        try {
            if (fread($in, strlen(self::MAGIC)) !== self::MAGIC) {
                throw new RuntimeException('Ce fichier n’est pas une sauvegarde chiffrée USK.');
            }
            $length = unpack('N', (string) fread($in, 4))[1] ?? 0;
            $key = $length > 0 && $length < 1024 ? sodium_crypto_box_seal_open((string) fread($in, $length), $pair) : false;
            if ($key === false) {
                throw new RuntimeException('Clé secrète incorrecte ou sauvegarde altérée.');
            }
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull((string) fread($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES), $key);
            sodium_memzero($key);
            while (! feof($in)) {
                $block = fread($in, self::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES);
                if ($block === '' || $block === false) {
                    break;
                }
                $result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $block);
                if ($result === false) {
                    throw new RuntimeException('Sauvegarde altérée : un bloc ne s’authentifie pas.');
                }
                fwrite($out, $result[0]);
                if ($result[1] === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                    $complete = fread($in, 1) === '';
                    break;
                }
            }
            if (! $complete) {
                throw new RuntimeException('Sauvegarde tronquée ou complétée : fin chiffrée absente.');
            }
        } catch (\Throwable $exception) {
            fclose($out);
            @unlink($target);
            throw $exception;
        } finally {
            fclose($in);
            if (is_resource($out)) {
                fclose($out);
            }
            sodium_memzero($pair);
        }
    }

    private static function decodeKey(string $encoded, int $length, string $kind): string
    {
        $key = base64_decode(trim($encoded), true);
        if ($key === false || strlen($key) !== $length) {
            throw new RuntimeException("Clé {$kind} de sauvegarde invalide.");
        }

        return $key;
    }

    /** @return resource */
    private static function open(string $path, string $mode)
    {
        $handle = @fopen($path, $mode);
        if ($handle === false) {
            throw new RuntimeException(str_starts_with($mode, 'x') ? 'Le fichier de destination existe déjà : '.$path : 'Fichier illisible : '.$path);
        }

        return $handle;
    }
}
