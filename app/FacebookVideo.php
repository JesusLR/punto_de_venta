<?php
namespace App;
use Illuminate\Database\Eloquent\Model;
class FacebookVideo extends Model
{
    protected $guarded=[];
    protected $casts=['pieces'=>'array','started_at'=>'datetime','scheduled_for'=>'datetime'];
    public function publication() { return $this->belongsTo(FacebookPublication::class,'publication_id'); }
    public function directoryPath(): string {
        if(!preg_match('/^[a-f0-9-]{36}$/D',$this->directory)) throw new \RuntimeException('Directorio inválido.');
        return storage_path('app/facebook-videos/'.$this->directory);
    }
}
