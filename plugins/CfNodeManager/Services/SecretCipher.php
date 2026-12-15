<?php

namespace Plugin\CfNodeManager\Services;

use Illuminate\Support\Facades\Crypt;

class SecretCipher
{
    public static function encrypt(string $plain): string
    {
        if ($plain === '') {
            throw new \RuntimeException('不能加密空密钥');
        }

        return Crypt::encryptString($plain);
    }

    public static function decrypt(?string $cipher): string
    {
        if ($cipher === null || $cipher === '') {
            return '';
        }

        try {
            return Crypt::decryptString($cipher);
        } catch (\Throwable $e) {
            throw new \RuntimeException('密钥解密失败：应用 APP_KEY 可能已变更');
        }
    }

    public static function randomPassword(int $length = 40): string
    {
        $alphabet = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $max = strlen($alphabet) - 1;
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $alphabet[random_int(0, $max)];
        }
        return $out;
    }

    public static function redact(string $text, array $secrets = []): string
    {
        foreach ($secrets as $secret) {
            if (is_string($secret) && strlen($secret) >= 6) {
                $text = str_replace($secret, '[REDACTED]', $text);
            }
        }

        $text = preg_replace('/([?&](?:token|key|secret|password|admin)=)[^&\s]+/i', '$1[REDACTED]', $text) ?? $text;
        $text = preg_replace('/(Bearer\s+)[A-Za-z0-9._\-]+/i', '$1[REDACTED]', $text) ?? $text;

        return $text;
    }
}
