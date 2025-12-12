<?php
// app/Http/Controllers/MrbsNotificationController.php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Carbon\Carbon;

class MrbsNotificationController extends Controller
{
    /**
     * Handle MRBS notification
     * POST /api/mrbs-notify
     */
    public function handleNotification(Request $request)
    {
        // Validate request
        $validated = $request->validate([
            'booking_id' => 'required|integer',
            'recipient_email' => 'required|email',
            'action' => 'required|string|in:booking_confirmation,booking_update,booking_cancellation',
        ]);
        
        try {
            // Get booking details from MRBS
            $booking = $this->getMrbsBooking($validated['booking_id']);
            
            if (!$booking) {
                return response()->json([
                    'success' => false,
                    'message' => 'Booking not found in MRBS database'
                ], 404);
            }
            
            // Send email immediately
            $this->sendBookingEmail($booking, $validated['recipient_email'], $validated['action']);
            
            return response()->json([
                'success' => true,
                'message' => 'Email sent successfully',
                'booking_id' => $booking['id'],
                'recipient' => $validated['recipient_email'],
                'action' => $validated['action'],
                'timestamp' => Carbon::now()->toIso8601String()
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to process notification',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Get booking from MRBS database
     */
    private function getMrbsBooking($bookingId)
    {
        // Get booking details
        $booking = DB::connection('mrbs')
            ->table('mrbs_entry')
            ->where('id', $bookingId)
            ->first();
        
        if (!$booking) {
            return null;
        }
        
        // Convert to array
        $booking = (array) $booking;
        
        // Get room and area names
        if (!empty($booking['room_id'])) {
            $room = DB::connection('mrbs')
                ->table('mrbs_room')
                ->where('id', $booking['room_id'])
                ->value('room_name');
            $booking['room_name'] = $room ?: 'Unknown Room';
        } else {
            $booking['room_name'] = 'Not specified';
        }
        
        if (!empty($booking['area_id'])) {
            $area = DB::connection('mrbs')
                ->table('mrbs_area')
                ->where('id', $booking['area_id'])
                ->value('area_name');
            $booking['area_name'] = $area ?: 'Unknown Area';
        } else {
            $booking['area_name'] = 'Not specified';
        }
        
        return $booking;
    }
    
    /**
     * Send booking email
     */
    private function sendBookingEmail($booking, $recipient, $action)
    {
        // Determine email subject
        $subjectMap = [
            'booking_confirmation' => "Booking Confirmation: {$booking['name']}",
            'booking_update' => "Booking Updated: {$booking['name']}",
            'booking_cancellation' => "Booking Cancelled: {$booking['name']}",
        ];
        
        $subject = $subjectMap[$action] ?? "Booking Notification: {$booking['name']}";
        
        // Format times
        $startTime = Carbon::parse($booking['start_time'])->format('F j, Y g:i A');
        $endTime = Carbon::parse($booking['end_time'])->format('F j, Y g:i A');
        
        // Calculate duration
        $duration = Carbon::parse($booking['end_time'])->diffInMinutes(Carbon::parse($booking['start_time']));
        $durationHours = floor($duration / 60);
        $durationMinutes = $duration % 60;
        $durationString = sprintf("%d hours %d minutes", $durationHours, $durationMinutes);
        
        // Booking status (MRBS uses 0=confirmed, 1=tentative)
        $status = $booking['status'] == 0 ? 'Confirmed' : 'Tentative';
        $type = $booking['type'] == 'I' ? 'Internal' : 'External';
        
        // Email data
        $emailData = [
            'booking' => $booking,
            'action' => $action,
            'subject' => $subject,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'duration' => $durationString,
            'status' => $status,
            'type' => $type,
            'room_display' => "{$booking['area_name']} - {$booking['room_name']}",
            'headline' => match($action) {
                'booking_confirmation' => 'scheduled',
                'booking_update' => 'updated',
                'booking_cancellation' => 'cancelled',
                default => 'notified'
            },
        ];
        
        // Send email
        Mail::send('emails.booking-notification', $emailData, function ($message) use ($recipient, $subject) {
            $message->to($recipient)
                ->subject($subject)
                ->from(
                    env('MAIL_FROM_ADDRESS'),
                    env('MAIL_FROM_NAME')
                );
        });
    }
    
    /**
     * Health check endpoint
     */
    public function healthCheck()
    {
        // Test database connection
        try {
            DB::connection()->getPdo();
            $dbStatus = 'connected';
        } catch (\Exception $e) {
            $dbStatus = 'disconnected';
        }
        
        return response()->json([
            'status' => 'healthy',
            'service' => 'MRBS Email Notification Service',
            'timestamp' => Carbon::now()->toIso8601String(),
            'database' => $dbStatus,
            'version' => '1.0.0'
        ]);
    }
    
    /**
     * Test email endpoint
     */
    public function testEmail(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);
        
        try {
            Mail::send('emails.test', [], function ($message) use ($request) {
                $message->to($request->email)
                    ->subject('Test Email from MRBS Notification Service')
                    ->from(
                        env('MAIL_FROM_ADDRESS'),
                        env('MAIL_FROM_NAME')
                    );
            });
            
            return response()->json([
                'success' => true,
                'message' => 'Test email sent successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to send test email',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}