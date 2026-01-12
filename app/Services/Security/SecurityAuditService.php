<?php

namespace App\Services\Security;

use App\Models\SecurityAuditLog;
use Illuminate\Support\Facades\Log;

class SecurityAuditService
{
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
            'context' => $context,
            'risk_level' => $riskLevel
        ]);

        // Trigger alerts for high-risk events
        if (in_array($riskLevel, ['high', 'critical'])) {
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
        Log::info('Security audit log', $data);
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

        Log::critical('Security alert triggered', [
            'event' => $event,
            'context' => $context,
            'risk_level' => $riskLevel
        ]);
    }

    private function sendSecurityNotification(array $data): void
    {
        // Implementation depends on notification system
        // Could be email, Slack, webhook, etc.
        Log::critical('Security notification sent', $data);
    }
}
