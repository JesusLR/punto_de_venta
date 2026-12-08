<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
class AddAutomaticFacebookReels extends Migration
{
    public function up() {
        Schema::table('facebook_editorial_plans',function(Blueprint $t) {
            $t->boolean('automatic_videos')->default(false);
            $t->unsignedTinyInteger('video_count')->default(4);
            $t->unsignedBigInteger('video_user_id')->nullable();
        });
        Schema::table('facebook_videos',function(Blueprint $t) {
            $t->unsignedBigInteger('publication_id')->nullable()->unique();
            $t->timestamp('scheduled_for')->nullable()->index();
            $t->string('file_hash',64)->nullable();
            $t->string('context_hash',64)->nullable();
        });
        Schema::table('facebook_publications',function(Blueprint $t) {$t->string('reel_stage',24)->nullable();});
    }
    public function down() {
        Schema::table('facebook_publications',function(Blueprint $t) {$t->dropColumn('reel_stage');});
        Schema::table('facebook_videos',function(Blueprint $t) {$t->dropUnique(['publication_id']);$t->dropColumn(['publication_id','scheduled_for','file_hash','context_hash']);});
        Schema::table('facebook_editorial_plans',function(Blueprint $t) {$t->dropColumn(['automatic_videos','video_count','video_user_id']);});
    }
}
