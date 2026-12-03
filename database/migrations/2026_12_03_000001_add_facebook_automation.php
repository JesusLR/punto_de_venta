<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddFacebookAutomation extends Migration
{
    public function up()
    {
        Schema::table('facebook_publication_slots', function (Blueprint $t) {
            $t->json('template_ids')->nullable();
        });
        Schema::table('facebook_publications', function (Blueprint $t) {
            $t->unsignedBigInteger('message_template_id')->nullable();
            $t->text('snapshot_template')->nullable();
            $t->text('snapshot_post_template')->nullable();
        });
        Schema::create('facebook_automation_reports', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->string('report_key')->unique();
            $t->json('payload');
            $t->timestamps();
        });
    }
    public function down()
    {
        Schema::dropIfExists('facebook_automation_reports');
        Schema::table('facebook_publications', function (Blueprint $t) {
            $t->dropColumn(['message_template_id', 'snapshot_template', 'snapshot_post_template']);
        });
        Schema::table('facebook_publication_slots', function (Blueprint $t) { $t->dropColumn('template_ids'); });
    }
}
