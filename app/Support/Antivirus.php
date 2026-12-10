<?php

namespace App\Support;

use RuntimeException;

/**
 * Client clamd (protocole INSTREAM) : le fichier est envoyé en flux au service ClamAV local, jamais à un tiers.
 * Désactivé tant que SECURITY_CLAMAV_SOCKET n'est pas renseigné (ex. unix:///var/run/clamav/clamd.ctl).
 */
final class Antivirus
{
    private const CHUNK = 65536;

    public function enabled(): bool
    {
        return (string) config('security.antivirus.socket') !== '';
    }

    /** @return string|null nom de la signature détectée, null si le fichier est sain */
    public function scan(string $path): ?string
    {
        $socket = @stream_socket_client((string) config('security.antivirus.socket'), $code, $error, (float) config('security.antivirus.timeout', 15));
        if ($socket === false) {
            throw new RuntimeException("Antivirus injoignable ({$error}).");
        }
        stream_set_timeout($socket, (int) config('security.antivirus.timeout', 15));
        $file = @fopen($path, 'rb');
        if ($file === false) {
            fclose($socket);
            throw new RuntimeException('Fichier téléversé illisible.');
        }
        try {
            fwrite($socket, "zINSTREAM\0");
            while (! feof($file)) {
                $chunk = (string) fread($file, self::CHUNK);
                if ($chunk !== '') {
                    fwrite($socket, pack('N', strlen($chunk)).$chunk);
                }
            }
            fwrite($socket, pack('N', 0));
            $reply = trim((string) stream_get_contents($socket), "\0\r\n ");
        } finally {
            fclose($file);
            fclose($socket);
        }
        if (preg_match('/^stream: OK$/', $reply)) {
            return null;
        }
        if (preg_match('/^stream: (.+) FOUND$/', $reply, $match)) {
            return $match[1];
        }
        throw new RuntimeException('Réponse antivirus inattendue : '.mb_substr($reply, 0, 120));
    }
}
