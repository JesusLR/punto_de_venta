<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddFacebookStories extends Migration
{
    public function up()
    {
        Schema::table('facebook_publication_slots', function (Blueprint $t) {
            $t->string('destination', 12)->default('feed');
            $t->unsignedTinyInteger('story_count')->default(3);
        });
        Schema::table('facebook_publications', function (Blueprint $t) {
            $t->unsignedBigInteger('parent_publication_id')->nullable()->index();
            $t->string('destination', 12)->default('feed');
            $t->string('requested_destination', 12)->nullable();
            $t->unsignedTinyInteger('requested_story_count')->nullable();
            $t->json('selection_ids')->nullable();
            $t->string('story_asset')->nullable();
            $t->string('story_asset_hash', 64)->nullable();
        });
    }
    public function down()
    {
        Schema::table('facebook_publications', function (Blueprint $t) {
            $t->dropIndex(['parent_publication_id']);
            $t->dropColumn(['parent_publication_id','destination','requested_destination','requested_story_count','selection_ids','story_asset','story_asset_hash']);
        });
        Schema::table('facebook_publication_slots', function (Blueprint $t) { $t->dropColumn(['destination','story_count']); });
    }
}
