<?php
namespace App;
use Illuminate\Database\Eloquent\Model;
class FacebookEditorialDay extends Model
{
    protected $guarded=[];
    protected $casts=['date'=>'date','completed_at'=>'datetime','plan_id'=>'integer','message_template_id'=>'integer'];
    public function plan() {return $this->belongsTo(FacebookEditorialPlan::class,'plan_id');}
    public function publications() {return $this->hasMany(FacebookPublication::class,'editorial_day_id')->orderBy('id','desc');}
}
