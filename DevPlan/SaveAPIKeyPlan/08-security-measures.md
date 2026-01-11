# Security Measures for API Key Storage and Management

## Overview
This document outlines comprehensive security measures for storing, managing, and protecting AI provider API keys in the translation application. The security framework follows industry best practices for handling sensitive credentials.

## Security Architecture

### 1. Defense in Depth Strategy

```mermaid
graph TD
    A[API Key Security] --> B[Encryption at Rest]
    A --> C[Encryption in Transit]
    A --> D[Access Control]
    A --> E[Audit & Monitoring]
    A --> F[Data Lifecycle Management]
    
    B --> B1[Laravel Encryption]
    B --> B2[Database Encryption]
    B --> B3[Key Rotation]
    
    C --> C1[HTTPS/TLS]
    C --> C2[API Authentication]
    C --> C3[Request Signing]
    
    D --> D1[Role-Based Access]
    D --> D2[Multi-Factor Auth]
    D --> D3[Session Management]
    
    E --> E1[Audit Logging]
    E --> E2[Anomaly Detection]
    E --> E3[Security Alerts]
    
    F --> F1[Data Retention]
    F --> F2[Secure Deletion]
    F --> F3[Backup Security]
```

## 1. API Key Encryption

### 1.1 Encryption Service

```php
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
            throw new ApiKeyEncryptionException('Failed to encrypt API key');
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
                throw new ApiKeyIntegrityException('API key integrity check failed');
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
            throw new ApiKeyDecryptionException('Failed to decrypt API key');
        }
    }
    
    /**
     * Generate secure key identifier for display
     */
    public function generateKeyIdentifier(string $apiKey): string
    {
        $keyLength = strlen($apiKey);
        
        if ($keyLength <= 12) {
            return security-measures.mdstr_repeat('*', $keyLength - 4) . substr($apiKey, -4);
        }
        
        $prefixLength = min(8, $keyLength / 3);
        $suffixLength = 4;
        $maskLength = $keyLength - $prefixLength - $suffixLength;
        
        return security-measures.mdsubstr($apiKey, 0, $prefixLength) 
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
```

### 1.2 Security Exceptions

```php
namespace App\Exceptions\Security;

class ApiKeyEncryptionException extends \Exception {}
class ApiKeyDecryptionException extends \Exception {}
class ApiKeyIntegrityException extends \Exception {}
class ApiKeyAccessException extends \Exception {}
```

## 2. Access Control

### 2.1 API Key Access Policy

```php
namespace App\Policies;

use App\Models\User;
use App\Models\UserApiKey;

class ApiKeyPolicy
{
    /**
     * Determine if the user can view the API key
     */
    public function view(User $user, UserApiKey $apiKey): bool
    {
        return $this->ownsApiKey($user, $apiKey) && $this->hasValidSession($user);
    }
    
    /**
     * Determine if the user can create API keys
     */
    public function create(User $user): bool
    {
        return $this->hasValidSession($user) && !$this->isRateLimited($user);
    }
    
    /**
     * Determine if the user can update the API key
     */
    public function update(User $user, UserApiKey $apiKey): bool
    {
        return $this->ownsApiKey($user, $apiKey) && $this->hasValidSession($user);
    }
    
    /**
     * Determine if the user can delete the API key
     */
    public function delete(User $user, UserApiKey $apiKey): bool
    {
        return $this->ownsApiKey($user, $apiKey) && $this->hasValidSession($user);
    }
    
    /**
     * Determine if the user can manage models for the API key
     */
    public function manageModels(User $user, UserApiKey $apiKey): bool
    {
        return $this->ownsApiKey($user, $apiKey) && $this->hasValidSession($user);
    }
    
    private function ownsApiKey(User $user, UserApiKey $apiKey): bool
    {
        return $user->id === $apiKey->user_id;
    }
    
    private function hasValidSession(User $user): bool
    {
        // Check for recent activity and valid session
        return $user->last_activity_at && 
               $user->last_activity_at->gt(now()->subMinutes(30));
    }
    
    private function isRateLimited(User $user): bool
    {
        $recentAttempts = Cache::get("api_key_creation_attempts:{$user->id}", 0);
        
        if ($recentAttempts >= 5) {
            return true;
        }
        
        Cache::put("api_key_creation_attempts:{$user->id}", $recentAttempts + 1, now()->addHour());
        return false;
    }
}
```

### 2.2 Secure API Key Middleware

```php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Services\Security\ApiKeyEncryptionService;

class SecureApiKeyAccess
{
    public function __construct(
        private readonly ApiKeyEncryptionService $encryptionService
    ) {}
    
    public function handle(Request $request, Closure $next)
    {
        // Add security headers
        $response = $next($request);
        
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-XSS-Protection', '1; mode=block');
        $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        
        // Sanitize API key responses
        if ($request->routeIs('api.v1.keys*')) {
            $this->sanitizeApiKeyResponse($response);
        }
        
        return $response;
    }
    
    private function sanitizeApiKeyResponse($response): void
    {
        $content = $response->getOriginalContent();
        
        if (is_array($content) && isset($content['data'])) {
            $this->redactSensitiveData($content['data']);
            $response->setContent($content);
        }
    }
    
    private function redactSensitiveData(array &$data): void
    {
        foreach ($data as $key => &$value) {
            if ($key === 'encrypted_api_key') {
                unset($data[$key]);
            } elseif (is_array($value)) {
                $this->redactSensitiveData($value);
            }
        }
    }
}
```

## 3. Audit and Monitoring

### 3.1 Security Audit Service

```php
namespace App\Services\Security;

use Illuminate\Support\Facades\Log;
use App\Models\SecurityAuditLog;

class SecurityAuditService
{
    public function __construct(
        private readonly Logger $securityLogger
    ) {}
    
    /**
     * Log API key access
     */
    public function logApiKeyAccess(int $userId, int $apiKeyId, string $action, array $context = []): void
    {
        $this->createAuditLog([
            'user_id' => $userId,
            'resource_type' => 'api_key',
            'resource_id' => $apiKeyId,
            'action' => $action,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'context' => $context,
            'risk_level' => $this->assessRiskLevel($action, $context)
        ]);
    }
    
    /**
     * Log security events
     */
    public function logSecurityEvent(string $event, array $context = [], string $riskLevel = 'medium'): void
    {
        $this->createAuditLog([
            'user_id' => auth()->id(),
            'resource_type' => 'system',
            'resource_id' => null,
            'action' => $event,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'context' => $context,
            'risk_level' => $riskLevel
        ]);
        
        // Trigger alerts for high-risk events
        if ($riskLevel === 'high' || $riskLevel === 'critical') {
            $this->triggerSecurityAlert($event, $context, $riskLevel);
        }
    }
    
    /**
     * Detect suspicious patterns
     */
    public function detectSuspiciousActivity(int $userId): array
    {
        $suspiciousPatterns = [];
        
        // Check for rapid API key creation
        $recentKeyCreations = SecurityAuditLog::where('user_id', $userId)
            ->where('action', 'api_key_created')
            ->where('created_at', '>', now()->subHour())
            ->count();
            
        if ($recentKeyCreations > 3) {
            $suspiciousPatterns[] = 'rapid_api_key_creation';
        }
        
        // Check for multiple failed decryption attempts
        $failedDecryptions = SecurityAuditLog::where('user_id', $userId)
            ->where('action', 'api_key_decryption_failed')
            ->where('created_at', '>', now()->subMinutes(15))
            ->count();
            
        if ($failedDecryptions > 5) {
            $suspiciousPatterns[] = 'multiple_decryption_failures';
        }
        
        // Check for access from unusual locations
        $recentIPs = SecurityAuditLog::where('user_id', $userId)
            ->where('created_at', '>', now()->subDay())
            ->distinct('ip_address')
            ->pluck('ip_address');
            
        if ($recentIPs->count() > 5) {
            $suspiciousPatterns[] = 'multiple_geographic_locations';
        }
        
        return $suspiciousPatterns;
    }
    
    private function createAuditLog(array $data): void
    {
        SecurityAuditLog::create(array_merge($data, [
            'created_at' => now()
        ]));
        
        // Also log to file for backup
        $this->securityLogger->info('Security audit log', $data);
    }
    
    private function assessRiskLevel(string $action, array $context): string
    {
        $highRiskActions = ['api_key_deleted', 'api_key_exported', 'admin_access_granted'];
        $mediumRiskActions = ['api_key_created', 'api_key_updated', 'models_modified'];
        
        if (in_array($action, $highRiskActions)) {
            return 'high';
        }
        
        if (in_array($action, $mediumRiskActions)) {
            return 'medium';
        }
        
        // Check context for risk factors
        if (isset($context['failed_attempt']) && $context['failed_attempt']) {
            return 'medium';
        }
        
        return 'low';
    }
    
    private function triggerSecurityAlert(string $event, array $context, string $riskLevel): void
    {
        // Send notification to security team
        $this->sendSecurityNotification([
            'event' => $event,
            'context' => $context,
            'risk_level' => $riskLevel,
            'timestamp' => now()->toISOString(),
            'requires_immediate_action' => $riskLevel === 'critical'
        ]);
    }
    
    private function sendSecurityNotification(array $data): void
    {
        // Implementation depends on notification system
        // Could be email, Slack, webhook, etc.
        Log::critical('Security alert triggered', $data);
    }
}
```

### 3.2 Security Audit Log Model

```php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class SecurityAuditLog extends Model
{
    use HasFactory;
    
    protected $fillable = [
        'user_id',
        'resource_type',
        'resource_id',
        'action',
        'ip_address',
        'user_agent',
        'context',
        'risk_level',
        'created_at'
    ];
    
    protected $casts = [
        'context' => 'json',
        'created_at' => 'datetime'
    ];
    
    /**
     * Get the user that performed the action
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }
    
    /**
     * Scope to get high-risk events
     */
    public function scopeHighRisk($query)
    {
        return $query->where('risk_level', 'high');
    }
    
    /**
     * Scope to get recent events
     */
    public function scopeRecent($query, int $hours = 24)
    {
        return $query->where('created_at', '>', now()->subHours($hours));
    }
}
```

## 4. Database Security

### 4.1 Secure Database Configuration

```php
// config/database-security.php
return [
    'encryption' => [
        'api_key_table' => env('DB_ENCRYPT_API_KEYS', true),
        'encryption_algorithm' => 'AES-256-CBC',
        'key_rotation_days' => env('KEY_ROTATION_DAYS', 90),
    ],
    
    'access_control' => [
        'require_ip_whitelist' => env('REQUIRE_IP_WHITELIST', false),
        'session_timeout_minutes' => env('SESSION_TIMEOUT_MINUTES', 30),
        'max_concurrent_sessions' => env('MAX_CONCURRENT_SESSIONS', 3),
    ],
    
    'audit' => [
        'log_all_access' => env('LOG_ALL_ACCESS', true),
        'retention_days' => env('AUDIT_RETENTION_DAYS', 365),
        'alert_on_failures' => env('ALERT_ON_FAILURES', true),
    ]
];
```

### 4.2 Database Migration for Security

```php
// database/migrations/xxxx_xx_xx_xx_create_security_audit_logs_table.php
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('resource_type', 50); // api_key, model, user, system
            $table->string('resource_id')->nullable();
            $table->string('action', 100);
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->json('context')->nullable();
            $table->enum('risk_level', ['low', 'medium', 'high', 'critical'])->default('low');
            $table->timestamp('created_at')->useCurrent();
            
            $table->index(['user_id', 'created_at']);
            $table->index(['resource_type', 'action']);
            $table->index('risk_level');
            $table->index('created_at');
        });
    }
    
    public function down(): void
    {
        Schema::dropIfExists('security_audit_logs');
    }
};
```

## 5. Key Rotation and Lifecycle Management

### 5.1 Key Rotation Service

```php
namespace App\Services\Security;

class KeyRotationService
{
    public function __construct(
        private readonly ApiKeyEncryptionService $encryptionService,
        private readonly Logger $logger
    ) {}
    
    /**
     * Rotate encryption keys for all API keys
     */
    public function rotateEncryptionKeys(): void
    {
        $this->logger->info('Starting API key encryption rotation');
        
        DB::transaction(function () {
            UserApiKey::chunk(100, function ($apiKeys) {
                foreach ($apiKeys as $apiKey) {
                    $this->rotateSingleKey($apiKey);
                }
            });
        });
        
        $this->logger->info('API key encryption rotation completed');
    }
    
    /**
     * Rotate a single API key encryption
     */
    private function rotateSingleKey(UserApiKey $apiKey): void
    {
        try {
            // Decrypt with old key
            $decryptedKey = $this->encryptionService->decryptApiKey(
                $apiKey->encrypted_api_key, 
                $apiKey->user_id
            );
            
            // Re-encrypt with new key
            $newEncryptedKey = $this->encryptionService->encryptApiKey(
                $decryptedKey, 
                $apiKey->user_id
            );
            
            // Update the record
            $apiKey->update([
                'encrypted_api_key' => $newEncryptedKey,
                'updated_at' => now()
            ]);
            
        } catch (\Exception $e) {
            $this->logger->error('Failed to rotate API key encryption', [
                'api_key_id' => $apiKey->id,
                'error' => $e->getMessage()
            ]);
        }
    }
    
    /**
     * Schedule key rotation
     */
    public function scheduleKeyRotation(): void
    {
        $lastRotation = Cache::get('last_key_rotation', 0);
        $rotationInterval = config('database-security.encryption.key_rotation_days', 90) * 24 * 60;
        
        if (now()->timestamp - $lastRotation > $rotationInterval) {
            $this->rotateEncryptionKeys();
            Cache::put('last_key_rotation', now()->timestamp);
        }
    }
}
```

## 6. Security Testing and Validation

### 6.1 Security Test Suite

```php
namespace App\Tests\Security;

use Tests\TestCase;
use App\Services\Security\ApiKeyEncryptionService;

class SecurityTest extends TestCase
{
    public function test_api_key_encryption_is_reversible(): void
    {
        $encryptionService = new ApiKeyEncryptionService();
        $originalKey = 'sk-test123456789';
        $userId = 1;
        
        $encrypted = $encryptionService->encryptApiKey($originalKey, $userId);
        $decrypted = $encryptionService->decryptApiKey($encrypted, $userId);
        
        $this->assertEquals($originalKey, $decrypted);
        $this->assertNotEquals($originalKey, $encrypted);
    }
    
    public function test_api_key_integrity_check(): void
    {
        $encryptionService = new ApiKeyEncryptionService();
        $originalKey = 'sk-test123456789';
        $userId = 1;
        
        $encrypted = $encryptionService->encryptApiKey($originalKey, $userId);
        
        // Tamper with encrypted data
        $tampered = substr($encrypted, 0, -5) . 'xxxxx';
        
        $this->expectException(\App\Exceptions\Security\ApiKeyIntegrityException::class);
        $encryptionService->decryptApiKey($tampered, $userId);
    }
    
    public function test_key_identifier_generation(): void
    {
        $encryptionService = new ApiKeyEncryptionService();
        $apiKey = 'sk-test123456789abcdef';
        
        $identifier = $encryptionService->generateKeyIdentifier($apiKey);
        
        $this->assertStringContainsString('sk-test', $identifier);
        $this->assertStringContainsString('cdef', $identifier);
        $this->assertStringContainsString('***', $identifier);
        $this->assertLessThan(strlen($apiKey), strlen($identifier));
    }
}
```

## 7. Security Monitoring and Alerts

### 7.1 Security Dashboard

```php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Security\SecurityAuditService;

class SecurityController extends Controller
{
    public function __construct(
        private readonly SecurityAuditService $securityService
    ) {}
    
    public function dashboard()
    {
        $recentEvents = $this->securityService->getRecentSecurityEvents(24);
        $highRiskEvents = $this->securityService->getHighRiskEvents(7);
        $suspiciousActivity = $this->securityService->getSuspiciousActivity();
        
        return view('admin.security.dashboard', compact(
            'recentEvents', 'highRiskEvents', 'suspiciousActivity'
        ));
    }
    
    public function auditLog()
    {
        $filters = request()->only(['user_id', 'action', 'risk_level', 'date_range']);
        
        $auditLogs = $this->securityService->getAuditLogs($filters);
        
        return view('admin.security.audit', compact('auditLogs', 'filters'));
    }
}
```

## Security Best Practices Implementation

### 1. Environment Security
- Use environment variables for encryption keys
- Implement proper key management for production
- Regular security updates and patches

### 2. Application Security
- Input validation and sanitization
- SQL injection prevention
- XSS protection
- CSRF protection

### 3. Infrastructure Security
- HTTPS enforcement
- Secure headers implementation
- Rate limiting
- DDoS protection

### 4. Data Protection
- Encryption at rest and in transit
- Secure backup procedures
- Data retention policies
- GDPR compliance considerations

## Incident Response Plan

### 1. Security Incident Types
- API key compromise
- Unauthorized access attempts
- Data breach
- System intrusion

### 2. Response Procedures
1. **Detection**: Automated monitoring and alerts
2. **Assessment**: Determine scope and impact
3. **Containment**: Isolate affected systems
4. **Eradication**: Remove threat and vulnerabilities
5. **Recovery**: Restore normal operations
6. **Lessons Learned**: Update security measures

### 3. Communication Plan
- Internal notification procedures
- Customer communication templates
- Regulatory reporting requirements
- Public relations guidelines

This comprehensive security framework ensures that API keys are protected with multiple layers of security, monitored continuously, and managed throughout their lifecycle with proper access controls and audit trails.
