<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
class AddFacebookSelectionReplacements extends Migration
{
    public function up() {
        Schema::table('facebook_publications',function(Blueprint $t){$t->json('replacement_selection')->nullable();});
        Schema::table('facebook_videos',function(Blueprint $t){$t->unsignedBigInteger('selection_slot_id')->nullable();});
        Schema::create('facebook_selection_overrides',function(Blueprint $t){
            $t->bigIncrements('id');$t->string('occurrence_key',100)->unique();$t->unsignedBigInteger('slot_id')->index();
            $t->unsignedBigInteger('user_id');$t->json('product_ids');$t->string('context_hash',64);$t->timestamps();
        });
    }
    public function down() {
        Schema::dropIfExists('facebook_selection_overrides');
        Schema::table('facebook_videos',function(Blueprint $t){$t->dropColumn('selection_slot_id');});
        Schema::table('facebook_publications',function(Blueprint $t){$t->dropColumn('replacement_selection');});
    }
}
