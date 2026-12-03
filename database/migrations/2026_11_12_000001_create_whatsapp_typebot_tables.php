<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
class CreateWhatsappTypebotTables extends Migration
{
    public function up()
    {
        Schema::create('whatsapp_bot_sessions', function (Blueprint $t) {
            $t->bigIncrements('id'); $t->string('session_id', 36); $t->string('chat_id', 100);
            $t->string('state', 20)->default('inactive'); $t->unsignedInteger('revision')->default(0);
            $t->text('context')->nullable(); $t->timestamp('last_activity_at')->nullable(); $t->timestamps();
            $t->unique(['session_id', 'chat_id']);
        });
        Schema::create('whatsapp_bot_events', function (Blueprint $t) {
            $t->bigIncrements('id'); $t->unsignedBigInteger('bot_session_id')->index();
            $t->string('fingerprint', 64)->unique(); $t->string('event', 30);
            $t->unsignedInteger('revision'); $t->string('status', 20)->default('pending');
            $t->text('payload')->nullable(); $t->timestamps();
        });
        Schema::create('whatsapp_typebot_jobs', function (Blueprint $t) {
            $t->bigIncrements('id'); $t->string('queue')->index(); $t->longText('payload');
            $t->unsignedTinyInteger('attempts'); $t->unsignedInteger('reserved_at')->nullable();
            $t->unsignedInteger('available_at'); $t->unsignedInteger('created_at');
        });
    }
    public function down()
    {
        Schema::dropIfExists('whatsapp_typebot_jobs'); Schema::dropIfExists('whatsapp_bot_events'); Schema::dropIfExists('whatsapp_bot_sessions');
    }
}
