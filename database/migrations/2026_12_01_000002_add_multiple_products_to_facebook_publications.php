<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema, DB};

class AddMultipleProductsToFacebookPublications extends Migration
{
    public function up()
    {
        Schema::table('facebook_publication_slots', function (Blueprint $t) {
            $t->unsignedTinyInteger('product_count')->default(1);
        });
        Schema::create('facebook_publication_items', function (Blueprint $t) {
            $t->engine = 'InnoDB';
            $t->bigIncrements('id');
            $t->unsignedBigInteger('facebook_publication_id');
            $t->unsignedBigInteger('product_id')->index();
            $t->string('product_name');
            $t->text('caption');
            $t->string('photo');
            $t->string('fingerprint', 64);
            $t->string('facebook_photo_id', 100)->nullable();
            $t->timestamps();
            $t->unique(['facebook_publication_id', 'product_id'], 'fb_publication_product_unique');
            $t->foreign('facebook_publication_id')->references('id')->on('facebook_publications')->onDelete('cascade');
        });
        // Keep the current schedule and history, but require deliberate reactivation after this upgrade.
        DB::table('facebook_publication_settings')->where('id', 1)->update(['enabled' => false]);
        DB::table('facebook_publications')->where('status', 'draft')->update([
            'status' => 'skipped', 'reason' => 'Vista previa anterior a la actualización. Genera otra antes de publicar.',
        ]);
    }

    public function down()
    {
        DB::table('facebook_publication_settings')->where('id', 1)->update(['enabled' => false]);
        Schema::dropIfExists('facebook_publication_items');
        Schema::table('facebook_publication_slots', function (Blueprint $t) { $t->dropColumn('product_count'); });
    }
}
