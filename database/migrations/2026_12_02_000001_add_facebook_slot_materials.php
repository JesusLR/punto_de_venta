<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddFacebookSlotMaterials extends Migration
{
    public function up()
    {
        Schema::table('facebook_publication_slots', function (Blueprint $t) { $t->text('material_ids')->nullable(); });
    }

    public function down()
    {
        Schema::table('facebook_publication_slots', function (Blueprint $t) { $t->dropColumn('material_ids'); });
    }
}
