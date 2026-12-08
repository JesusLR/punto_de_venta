<?php
namespace App;
use Illuminate\Database\Eloquent\Model;
class FacebookEditorialPlan extends Model
{
    protected $guarded=[];
    protected $casts=['enabled'=>'boolean','automatic_videos'=>'boolean','video_count'=>'integer','video_user_id'=>'integer','slot_id'=>'integer','start_date'=>'date','end_date'=>'date'];
    public function days() {return $this->hasMany(FacebookEditorialDay::class,'plan_id')->orderBy('date');}
    public function slot() {return $this->belongsTo(FacebookPublicationSlot::class,'slot_id');}
}
