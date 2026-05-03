<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WhatsAppAccount extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'whatsapp_accounts'; // Fix for the table name discrepancy
    
    protected $guarded = [];

    protected $hidden = [
        'meta_app_secret',
        'access_token',
        'verify_token',
        'webhook_secret',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function business()
    {
        return $this->belongsTo(Business::class);
    }
}
