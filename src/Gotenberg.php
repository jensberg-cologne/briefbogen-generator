<?php
declare(strict_types=1);

/**
 * Minimaler Client für Gotenberg.
 * Aktuell genutzt: PDF -> PDF/A-2b (Archivformat) über die PDF-Engines-Route.
 */
final class Gotenberg
{
    /**
     * Wandelt ein fertiges PDF (Bytes) in PDF/A-2b um und liefert die neuen PDF-Bytes.
     */
    public static function toPdfA(string $pdfBytes, string $filename = 'dokument.pdf'): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pdfa_');
        file_put_contents($tmp, $pdfBytes);
        try {
            $ch = curl_init(GOTENBERG_URL . '/forms/pdfengines/convert');
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 90,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_POSTFIELDS     => [
                    'files' => new CURLFile($tmp, 'application/pdf', $filename),
                    'pdfa'  => 'PDF/A-2b',
                ],
            ]);
            $res  = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err  = curl_error($ch);
            curl_close($ch);
        } finally {
            @unlink($tmp);
        }
        if ($res === false || $code !== 200 || !str_starts_with((string)$res, '%PDF')) {
            throw new RuntimeException('Gotenberg PDF/A-Konvertierung fehlgeschlagen (HTTP ' . $code . ') ' . $err . ' ' . substr((string)$res, 0, 300));
        }
        return $res;
    }

    public static function healthy(): bool
    {
        $ch = curl_init(GOTENBERG_URL . '/health');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 3, CURLOPT_CONNECTTIMEOUT => 2]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $code === 200;
    }
}
