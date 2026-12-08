<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
class CreateFacebookVideos extends Migration
{
    public function up() { Schema::create('facebook_videos', function(Blueprint $table) {
        $table->bigIncrements('id'); $table->unsignedBigInteger('user_id')->index();
        $table->string('status')->default('pending')->index(); $table->uuid('directory');
        $table->json('pieces'); $table->string('brand'); $table->string('phone')->nullable();
        $table->string('error')->nullable(); $table->timestamp('started_at')->nullable(); $table->timestamps();
    }); }
    public function down() { Schema::dropIfExists('facebook_videos'); }
}
