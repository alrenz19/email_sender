<?php
// app/Http\Controllers/Api/EmailController.php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\EmailService;
use Illuminate\Http\Request;

class EmailController extends Controller
{
    protected EmailService $emailService;
    
    public function __construct(EmailService $emailService)
    {
        $this->emailService = $emailService;
    }
    
    /**
     * Send all pending emails (that are older than 2 minutes)
     * POST /api/send-emails
     */
    public function sendEmails(Request $request)
    {
        try {
            $result = $this->emailService->sendPendingEmails();
            
            return response()->json([
                'success' => $result['success'],
                'message' => $result['message'],
                'data' => [
                    'processed' => $result['processed'],
                    'sent' => $result['sent'],
                    'failed' => $result['failed'],
                    'failed_emails' => $result['failed_emails'] ?? []
                ]
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error in sendEmails endpoint', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to process emails',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Get email queue status
     * GET /api/queue-status
     */
    public function getQueueStatus()
    {
        try {
            $stats = $this->emailService->getQueueStats();
            
            return response()->json([
                'success' => true,
                'data' => $stats,
                'timestamp' => now()->toIso8601String()
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error getting queue status', [
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to get queue status',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Force send all pending emails immediately (ignore 2-minute wait)
     * POST /api/send-emails-immediately
     */
    public function sendEmailsImmediately(Request $request)
    {
        try {
            // Get all pending emails (regardless of age)
            $pendingEmails = \App\Models\EmailQueue::pending()
                ->orderBy('created_at', 'asc')
                ->get();
            
            if ($pendingEmails->isEmpty()) {
                return response()->json([
                    'success' => true,
                    'message' => 'No pending emails to send',
                    'data' => [
                        'processed' => 0,
                        'sent' => 0,
                        'failed' => 0
                    ]
                ]);
            }
            
            $sent = 0;
            $failed = 0;
            $failedEmails = [];
            
            Log::info('Sending emails immediately', [
                'total_emails' => $pendingEmails->count()
            ]);
            
            foreach ($pendingEmails as $email) {
                if ($this->emailService->sendImmediately($email)) {
                    $sent++;
                } else {
                    $failed++;
                    $failedEmails[] = [
                        'id' => $email->id,
                        'recipient' => $email->recipient,
                        'subject' => $email->subject
                    ];
                }
            }
            
            Log::info('Immediate email sending completed', [
                'processed' => $pendingEmails->count(),
                'sent' => $sent,
                'failed' => $failed
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Emails sent immediately',
                'data' => [
                    'processed' => $pendingEmails->count(),
                    'sent' => $sent,
                    'failed' => $failed,
                    'failed_emails' => $failedEmails
                ]
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error in sendEmailsImmediately', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to send emails immediately',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Retry failed emails
     * POST /api/retry-emails
     */
    public function retryEmails(Request $request)
    {
        try {
            $result = $this->emailService->retryFailedEmails();
            
            return response()->json([
                'success' => $result['success'],
                'message' => $result['message'],
                'data' => [
                    'processed' => $result['processed'],
                    'sent' => $result['sent'],
                    'failed' => $result['failed']
                ]
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error retrying emails', [
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to retry emails',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Cleanup old emails (maintenance endpoint)
     * POST /api/cleanup-emails
     */
    public function cleanupEmails(Request $request)
    {
        try {
            $days = $request->input('days', 30);
            $deleted = $this->emailService->cleanupOldSentEmails($days);
            
            return response()->json([
                'success' => true,
                'message' => 'Cleanup completed',
                'data' => [
                    'deleted_count' => $deleted,
                    'older_than_days' => $days
                ]
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error cleaning up emails', [
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to cleanup emails',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * View failed emails (for monitoring)
     * GET /api/failed-emails
     */
    public function getFailedEmails(Request $request)
    {
        try {
            $limit = $request->input('limit', 50);
            
            $failedEmails = \App\Models\EmailQueue::pending()
                ->orderBy('created_at', 'desc')
                ->limit($limit)
                ->get(['id', 'recipient', 'subject', 'action', 'created_at']);
            
            return response()->json([
                'success' => true,
                'data' => $failedEmails,
                'count' => $failedEmails->count()
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error getting failed emails', [
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to get failed emails',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Health check endpoint
     * GET /api/health
     */
    public function healthCheck()
    {
        try {
            // Test database connection
            \DB::connection()->getPdo();
            $dbStatus = 'connected';
            
            $mailConfig = [
                'host' => config('mail.mailers.smtp.host'),
                'port' => config('mail.mailers.smtp.port'),
                'from' => config('mail.from.address'),
                'encryption' => config('mail.mailers.smtp.encryption')
            ];
            
            return response()->json([
                'success' => true,
                'status' => 'healthy',
                'service' => 'Email Sender API',
                'timestamp' => now()->toIso8601String(),
                'database' => $dbStatus,
                'mail_config' => $mailConfig,
                'queue_stats' => $this->emailService->getQueueStats()
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'status' => 'unhealthy',
                'message' => 'Service is not healthy',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Test email endpoint (send test email)
     * POST /api/test-email
     */
    public function testEmail(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'message' => 'nullable|string'
        ]);
        
        try {
            $testMessage = $request->input('message', 'This is a test email from the Email Sender API.');
            
            Mail::html($testMessage, function ($message) use ($request) {
                $message->to($request->email)
                    ->subject('Test Email from Email Sender API')
                    ->from(
                        config('mail.from.address'),
                        config('mail.from.name')
                    );
            });
            
            Log::info('Test email sent', [
                'recipient' => $request->email
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Test email sent successfully'
            ]);
            
        } catch (\Exception $e) {
            Log::error('Failed to send test email', [
                'recipient' => $request->email,
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to send test email',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}