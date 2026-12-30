<?php
namespace App\Core;

/** Minimal HTTP client for Bot APIs (Telegram/Bale): cURL when available, stream fallback otherwise. */
class HttpClient
{
    /** @return array{0:int,1:string} [status, body] */
    public static function postForm(string $url, array $fields, int $timeout = 30): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $fields,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $timeout,
            ]);
            $body = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($body === false) throw new \RuntimeException('خطای شبکه: ' . $err);
            return [$status, (string)$body];
        }
        $body = http_build_query($fields);
        $ctx = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $body,
            'timeout' => $timeout,
            'ignore_errors' => true,
        ]]);
        $resp = @file_get_contents($url, false, $ctx);
        if ($resp === false) throw new \RuntimeException('خطای شبکه هنگام ارسال درخواست.');
        $status = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+ (\d+)#', $h, $m)) $status = (int)$m[1];
        }
        return [$status, (string)$resp];
    }

    /**
     * Multipart POST with one file field.
     * @param array $fields scalar form fields
     * @return array{0:int,1:string}
     */
    public static function postMultipart(string $url, array $fields, string $fileField, string $filePath, string $fileName, int $timeout = 60): array
    {
        if (!is_file($filePath)) throw new \RuntimeException('فایل ارسال یافت نشد: ' . $filePath);
        if (function_exists('curl_init') && class_exists('CURLFile')) {
            $post = $fields;
            $post[$fileField] = new \CURLFile($filePath, 'application/octet-stream', $fileName);
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $post,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $timeout,
            ]);
            $body = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($body === false) throw new \RuntimeException('خطای شبکه: ' . $err);
            return [$status, (string)$body];
        }
        // Stream fallback: manually built multipart body.
        $boundary = '----VetCRM' . bin2hex(random_bytes(8));
        $data = '';
        foreach ($fields as $k => $v) {
            $data .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$k}\"\r\n\r\n{$v}\r\n";
        }
        $data .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$fileField}\"; filename=\"{$fileName}\"\r\n"
            . "Content-Type: application/octet-stream\r\n\r\n";
        $data .= (string)file_get_contents($filePath) . "\r\n--{$boundary}--\r\n";
        $ctx = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: multipart/form-data; boundary={$boundary}\r\n",
            'content' => $data,
            'timeout' => $timeout,
            'ignore_errors' => true,
        ]]);
        $resp = @file_get_contents($url, false, $ctx);
        if ($resp === false) throw new \RuntimeException('خطای شبکه هنگام ارسال فایل.');
        $status = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+ (\d+)#', $h, $m)) $status = (int)$m[1];
        }
        return [$status, (string)$resp];
    }
}
