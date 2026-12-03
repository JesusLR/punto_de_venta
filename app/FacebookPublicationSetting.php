<?php
namespace App;

use Illuminate\Database\Eloquent\Model;

class FacebookPublicationSetting extends Model
{
    protected $guarded = [];
    protected $casts = ['enabled' => 'boolean', 'show_price' => 'boolean'];
}
