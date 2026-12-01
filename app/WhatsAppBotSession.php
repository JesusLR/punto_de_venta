<?php
namespace App;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
class WhatsAppBotSession extends Model
{
    protected $table = 'whatsapp_bot_sessions';
    protected $guarded = ['id'];
    protected $hidden = ['context'];
    protected $casts = ['last_activity_at' => 'datetime', 'revision' => 'integer'];
    public function getContextAttribute($value) { return $value ? json_decode(Crypt::decryptString($value), true) : []; }
    public function setContextAttribute($value) { $this->attributes['context'] = Crypt::encryptString(json_encode($value)); }
}
