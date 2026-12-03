<?php
namespace App;

use Illuminate\Database\Eloquent\Model;

class FacebookMessageTemplate extends Model
{
    protected $fillable = ['name', 'occasion', 'post_template', 'template'];
}
