<?php

namespace App\Services\Security;

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Log;

class ApiKeyEncryptionService
{
    private readonly Encrypter $encrypter;

    public function __construct()
    {
        $this->encrypter = app('encrypter');
    }

    /**
     * Encrypt API key with additional security layers
     */
    public function encryptApiKey(string $apiKey, int $userId): string
    {
        try {
            // 1. Add user-specific salt
            $saltedKey = $this->addUserSalt($apiKey, $userId);

            // 2. Compress before encryption (reduces pattern analysis)
            $compressedKey = gzcompress($saltedKey, 9);

            // 3. Encrypt with Laravel's encrypter
            $encryptedKey = $this->encrypter->encrypt($compressedKey);

            // 4. Add integrity check
            $integrityHash = hash_hmac('sha256', $encryptedKey, $this->getIntegrityKey());

            return base64_encode($encryptedKey . ':' . $integrityHash);

        } catch (\Exception $e) {
            Log::error('API key encryption failed', [
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);
            throw new \Exception('Failed to encrypt API key');
        }
    }

    /**
     * Decrypt API key with integrity verification
     */
    public function decryptApiKey(string $encryptedApiKey, int $userId): string
    {
        try {
            // 1. Decode base64 and split
            $decoded = base64_decode($encryptedApiKey);
            [$encryptedKey, $providedHash] = explode(':', $decoded, 2);

            // 2. Verify integrity
            $expectedHash = hash_hmac('sha256', $encryptedKey, $this->getIntegrityKey());
            if (!hash_equals($expectedHash, $providedHash)) {
                throw new \Exception('API key integrity check failed');
            }

            // 3. Decrypt with Laravel's encrypter
            $compressedKey = $this->encrypter->decrypt($encryptedKey);

            // 4. Decompress
            $saltedKey = gzuncompress($compressedKey);

            // 5. Remove user-specific salt
            return $this->removeUserSalt($saltedKey, $userId);

        } catch (\Exception $e) {
            Log::error('API key decryption failed', [
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);
            throw new \Exception('Failed to decrypt API key');
        }
    }

    /**
     * Generate secure key identifier for display
     */
    public function generateKeyIdentifier(string $apiKey): string
    {
        $keyLength = strlen($apiKey);

        if ($keyLength <= 12) {
            return str_repeat('*', $keyLength - 4) . substr($apiKey, -4);
        }

        $prefixLength = min(8, $keyLength / 3);
        $suffixLength = 4;
        $maskLength = $keyLength - $prefixLength - $suffixLength;

        return substr($apiKey, 0, $prefixLength)
               . str_repeat('*', $maskLength)
               . substr($apiKey, -$suffixLength);
    }

    private function addUserSalt(string $apiKey, int $userId): string
    {
        $salt = $this->getUserSalt($userId);
        return $apiKey . $salt;
    }

    private function removeUserSalt(string $saltedKey, int $userId): string
    {
        $salt = $this->getUserSalt($userId);
        return str_replace($salt, '', $saltedKey);
    }

    private function getUserSalt(int $userId): string
    {
        // Generate user-specific salt from user ID and app key
        $baseSalt = config('app.key');
        return hash_hmac('sha256', $userId . $baseSalt, substr($baseSalt, 0, 16));
    }

    private function getIntegrityKey(): string
    {
        return config('app.integrity_key', substr(config('app.key'), 0, 32));
    }
}
