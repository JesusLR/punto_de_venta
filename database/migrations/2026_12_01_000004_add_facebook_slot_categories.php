<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema, DB};

class AddFacebookSlotCategories extends Migration
{
    public function up()
    {
        Schema::table('facebook_publication_slots', function (Blueprint $t) { $t->text('category_ids')->nullable(); });
        foreach (DB::table('facebook_publication_slots')->get() as $slot) {
            $ids = $slot->rule === 'category' && $slot->category_id ? [(int) $slot->category_id] : [];
            DB::table('facebook_publication_slots')->where('id', $slot->id)->update(['category_ids' => json_encode($ids)]);
        }
    }

    public function down()
    {
        Schema::table('facebook_publication_slots', function (Blueprint $t) { $t->dropColumn('category_ids'); });
    }
}
