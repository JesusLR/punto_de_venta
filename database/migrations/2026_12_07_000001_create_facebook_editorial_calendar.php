<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateFacebookEditorialCalendar extends Migration
{
    public function up()
    {
        Schema::create('facebook_editorial_plans',function(Blueprint $t) {
            $t->bigIncrements('id');$t->unsignedBigInteger('slot_id')->index();$t->string('name');
            $t->date('start_date');$t->date('end_date');$t->boolean('enabled')->default(false);$t->timestamps();
        });
        Schema::create('facebook_editorial_days',function(Blueprint $t) {
            $t->bigIncrements('id');$t->unsignedBigInteger('plan_id')->index();$t->date('date');
            $t->string('title');$t->string('mode',12);$t->string('rule',20)->nullable();$t->string('destination',12)->default('feed');
            $t->unsignedBigInteger('message_template_id')->nullable();$t->text('notes')->nullable();
            $t->timestamp('completed_at')->nullable();$t->unsignedBigInteger('completed_by')->nullable();$t->timestamps();
            $t->unique(['plan_id','date']);
        });
        Schema::table('facebook_publications',function(Blueprint $t) {$t->unsignedBigInteger('editorial_day_id')->nullable()->index();});
    }
    public function down()
    {
        Schema::table('facebook_publications',function(Blueprint $t) {$t->dropIndex(['editorial_day_id']);$t->dropColumn('editorial_day_id');});
        Schema::dropIfExists('facebook_editorial_days');Schema::dropIfExists('facebook_editorial_plans');
    }
}
