<?php
// app/Models/EmailQueue.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailQueue extends Model
{
    protected $table = 'email_queue';
    
    protected $fillable = [
        'recipient',
        'subject',
        'body',
        'action',
        'sent_at'
    ];
    
    protected $casts = [
        'sent_at' => 'datetime',
        'created_at' => 'datetime'
    ];
    
    /**
     * Get pending emails (not sent yet)
     */
    public function scopePending($query)
    {
        return $query->whereNull('sent_at');
    }
    
    /**
     * Get emails older than X minutes (to wait 2 minutes)
     */
    public function scopeOlderThan($query, $minutes = 2)
    {
        $cutoffTime = now()->subMinutes($minutes);
        return $query->where('created_at', '<=', $cutoffTime);
    }
    
    /**
     * Mark email as sent
     */
    public function markAsSent()
    {
        $this->update(['sent_at' => now()]);
    }
}