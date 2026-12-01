<?php
namespace App;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
class WhatsAppBotEvent extends Model
{
    protected $table = 'whatsapp_bot_events';
    protected $guarded = ['id'];
    protected $hidden = ['payload'];
    protected $casts = ['revision' => 'integer'];
    public function getPayloadAttribute($value) { return $value ? json_decode(Crypt::decryptString($value), true) : []; }
    public function setPayloadAttribute($value) { $this->attributes['payload'] = $value === null ? null : Crypt::encryptString(json_encode($value)); }
}
