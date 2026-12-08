<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
class TrackFacebookReplacementHistory extends Migration
{
    public function up() {
        Schema::create('facebook_replacement_histories',function(Blueprint $t){$t->uuid('id')->primary();$t->json('product_ids');$t->timestamps();});
        foreach(['facebook_publications','facebook_videos'] as $table) Schema::table($table,function(Blueprint $t){$t->uuid('replacement_group')->nullable()->index();});
    }
    public function down() {
        foreach(['facebook_publications','facebook_videos'] as $table) Schema::table($table,function(Blueprint $t){$t->dropIndex(['replacement_group']);$t->dropColumn('replacement_group');});
        Schema::dropIfExists('facebook_replacement_histories');
    }
}
