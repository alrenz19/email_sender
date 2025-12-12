<?php
// app/Services/EmailService.php

namespace App\Services;

use App\Models\EmailQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;

class EmailService
{
    /**
     * Send pending emails that are older than 2 minutes
     */
    public function sendPendingEmails(): array
    {
        // Get emails that are pending AND older than 2 minutes
        $pendingEmails = EmailQueue::pending()
            ->olderThan(2)
            ->orderBy('created_at', 'asc')
            ->get();
        
        if ($pendingEmails->isEmpty()) {
            return [
                'success' => true,
                'message' => 'No pending emails to send (or emails are not old enough)',
                'processed' => 0,
                'sent' => 0,
                'failed' => 0
            ];
        }
        
        $sent = 0;
        $failed = 0;
        $failedEmails = [];
        
        foreach ($pendingEmails as $email) {
            try {
                $this->sendEmail($email);
                $this->markAsSentAndLog($email);
                $sent++;
                
                Log::info('Email sent successfully and deleted', [
                    'email_id' => $email->id,
                    'recipient' => $email->recipient,
                    'subject' => $email->subject
                ]);
                
            } catch (\Exception $e) {
                $failed++;
                $failedEmails[] = [
                    'id' => $email->id,
                    'recipient' => $email->recipient,
                    'error' => $e->getMessage()
                ];
                
                $this->logFailure($email, $e);
            }
        }
        
        // Log summary
        Log::info('Email processing completed', [
            'processed' => $pendingEmails->count(),
            'sent' => $sent,
            'failed' => $failed,
            'failed_emails' => $failedEmails
        ]);
        
        return [
            'success' => true,
            'message' => 'Email processing completed',
            'processed' => $pendingEmails->count(),
            'sent' => $sent,
            'failed' => $failed,
            'failed_emails' => $failedEmails
        ];
    }
    
    /**
     * Send single email immediately
     */
    public function sendImmediately(EmailQueue $email): bool
    {
        try {
            $this->sendEmail($email);
            $this->markAsSentAndLog($email);
            return true;
        } catch (\Exception $e) {
            $this->logFailure($email, $e);
            return false;
        }
    }
    
    /**
     * Send actual email via SMTP
     */
    private function sendEmail(EmailQueue $email): void
    {
        // Since the body is already HTML from MRBS, we'll send it as raw HTML
        Mail::html($email->body, function ($message) use ($email) {
            $message->to($email->recipient)
                ->subject($email->subject)
                ->from(
                    config('mail.from.address'),
                    config('mail.from.name')
                );
            
            // Optional: Add reply-to or CC if needed
            // $message->replyTo('noreply@example.com');
            // $message->cc('admin@example.com');
        });
    }
    
    /**
     * Mark email as sent and delete from queue
     */
    private function markAsSentAndLog(EmailQueue $email): void
    {
        // Log before deletion
        Log::info('Deleting sent email from queue', [
            'email_id' => $email->id,
            'recipient' => $email->recipient,
            'subject' => $email->subject,
            'created_at' => $email->created_at
        ]);
        
        // Delete the email from queue
        $email->delete();
    }
    
    /**
     * Log email failure details
     */
    private function logFailure(EmailQueue $email, \Exception $e): void
    {
        Log::error('Failed to send email (email kept in queue)', [
            'email_id' => $email->id,
            'recipient' => $email->recipient,
            'subject' => $email->subject,
            'error' => $e->getMessage(),
            'error_trace' => $e->getTraceAsString(),
            'email_body_preview' => substr($email->body, 0, 200) . '...'
        ]);
    }
    
    /**
     * Get email queue statistics
     */
    public function getQueueStats(): array
    {
        $total = EmailQueue::count();
        $pending = EmailQueue::pending()->count();
        $pendingOld = EmailQueue::pending()->olderThan(2)->count();
        
        // Note: We don't have 'sent' count anymore since we delete them
        // But we can check logs for sent emails
        
        return [
            'total' => $total,
            'pending' => $pending,
            'pending_older_than_2min' => $pendingOld
        ];
    }
    
    /**
     * Clean up old sent emails (optional - for maintenance)
     * This can be run periodically to clean up if you decide to keep them
     */
    public function cleanupOldSentEmails(int $days = 30): int
    {
        $cutoffDate = now()->subDays($days);
        $deleted = EmailQueue::whereNotNull('sent_at')
            ->where('sent_at', '<', $cutoffDate)
            ->delete();
        
        Log::info('Cleaned up old sent emails', [
            'deleted_count' => $deleted,
            'older_than_days' => $days,
            'cutoff_date' => $cutoffDate
        ]);
        
        return $deleted;
    }
    
    /**
     * Retry failed emails
     */
    public function retryFailedEmails(): array
    {
        $pendingEmails = EmailQueue::pending()->get();
        
        if ($pendingEmails->isEmpty()) {
            return [
                'success' => true,
                'message' => 'No pending emails to retry',
                'processed' => 0,
                'sent' => 0,
                'failed' => 0
            ];
        }
        
        Log::info('Retrying failed emails', [
            'count' => $pendingEmails->count()
        ]);
        
        return $this->sendPendingEmails();
    }
}