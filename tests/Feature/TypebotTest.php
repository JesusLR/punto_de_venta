<?php
namespace Tests\Feature;
use App\HomepageSetting;
use App\WhatsAppBotSession;
use App\WhatsAppBotEvent;
use App\Services\TypebotClient;
use App\Services\TypebotGateway;
use App\Services\OpenWaService;
use App\Jobs\ProcessTypebotEvent;
use Illuminate\Support\Facades\{Schema,DB,Http,Queue};
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;
class TypebotTest extends TestCase
{
    const SESSION = '12345678-1234-4123-8123-123456789abc';
    const CHAT = '529991234567@c.us';
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:', 'whatsapp_typebot.webhook_secret'=>str_repeat('s',64),'services.openwa.url'=>'https://openwa.test/api','services.openwa.system_key'=>'system-secret','services.openwa.session_id'=>self::SESSION]);
        Schema::create('homepage_settings', function(Blueprint $t) { $t->bigIncrements('id');$t->string('key')->unique();$t->text('value')->nullable();$t->timestamps(); });
        Schema::create('permissions', function(Blueprint $t) { $t->bigIncrements('id'); $t->string('slug'); });
        require_once database_path('migrations/2026_11_12_000001_create_whatsapp_typebot_tables.php');
        (new \CreateWhatsappTypebotTables)->up();
        foreach(['enabled'=>'1','host'=>'https://typebot.test','public_id'=>'joyeria','trigger'=>'JOYERIA','timeout'=>'30'] as $key=>$value) HomepageSetting::setValue('wa_typebot_'.$key,$value);
        Queue::fake(); Http::fake();
    }
    private function envelope($text='JOYERIA',array $extra=[],array $outer=[]): array
    {
        return array_merge(['event'=>'message.received','sessionId'=>self::SESSION,'data'=>array_merge(['id'=>'in-1','chatId'=>self::CHAT,'body'=>$text,'timestamp'=>time(),'fromMe'=>false,'type'=>'text','isGroup'=>false],$extra)],$outer);
    }
    private function webhook(array $payload, ?string $signature=null)
    {
        $raw=json_encode($payload);
        return $this->call('POST','/api/whatsapp/webhook',[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_ACCEPT'=>'application/json','HTTP_X_OPENWA_EVENT'=>$payload['event'],'HTTP_X_OPENWA_SIGNATURE'=>$signature??('sha256='.hash_hmac('sha256',$raw,str_repeat('s',64)))],$raw);
    }
    private function enqueue(array $payload): WhatsAppBotEvent
    {
        $this->assertTrue(app(TypebotGateway::class)->ingest($payload)); return WhatsAppBotEvent::latest('id')->firstOrFail();
    }
    private function process(WhatsAppBotEvent $event): void
    {
        app(TypebotGateway::class)->process($event->id,app(TypebotClient::class),app(OpenWaService::class));
    }
    private function providers($finished=false): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function($request) use($finished) {
            if(strpos($request->url(),'https://typebot.test/')===0) return Http::response(['sessionId'=>'typebot-session','messages'=>[['type'=>'text','content'=>['richText'=>[['type'=>'p','children'=>[['text'=>'Bienvenido a la joyería']]]]]]],'input'=>$finished?null:['type'=>'choice input','items'=>[['id'=>'one','content'=>'Catálogo'],['id'=>'two','content'=>'Horarios']]]]);
            if(strpos($request->url(),'/conversations/text')!==false) return Http::response(['status'=>'sent','id'=>'out-'.substr(md5($request['text']),0,12)]);
            return Http::response([],404);
        });
    }
    public function test_personal_messages_are_silent_and_not_stored_or_forwarded()
    {
        foreach(['Hola, ¿cómo estás?','MENU','oro','precio de tu coche','mi JOYERIA favorita','CODIGO ABC123'] as $text) $this->webhook($this->envelope($text))->assertOk()->assertJson(['processed'=>false]);
        $this->assertSame(0,WhatsAppBotSession::count());$this->assertSame(0,WhatsAppBotEvent::count()); Http::assertNothingSent();Queue::assertNothingPushed();
    }
    public function test_signature_and_session_are_required_before_processing()
    {
        $this->webhook($this->envelope(),'sha256=bad')->assertStatus(401);
        $this->webhook($this->envelope('JOYERIA',[],['sessionId'=>'another-session']))->assertStatus(403);
        config(['whatsapp_typebot.webhook_secret'=>'']);$this->webhook($this->envelope())->assertStatus(503);
        $this->assertSame(0,WhatsAppBotSession::count());Http::assertNothingSent();
    }
    public function test_opt_in_is_durable_deduplicated_and_encrypted()
    {
        $payload=$this->envelope('JOYERIA: quiero consultar');
        $this->webhook($payload)->assertOk()->assertJson(['processed'=>true]);
        $this->webhook($payload)->assertOk()->assertJson(['processed'=>false]);
        Queue::assertPushed(ProcessTypebotEvent::class,1);Http::assertNothingSent();
        $this->assertSame(1,WhatsAppBotEvent::count());
        $raw=DB::table('whatsapp_bot_events')->value('payload');$this->assertStringNotContainsString('quiero consultar',$raw);
        $job=new ProcessTypebotEvent(1);$this->assertSame('typebot',$job->connection);
    }
    public function test_groups_old_media_and_own_messages_cannot_activate()
    {
        foreach([['chatId'=>'123456@g.us','isGroup'=>true],['chatId'=>'status@broadcast'],['timestamp'=>time()-3600],['fromMe'=>true],['type'=>'image'],['id'=>'']] as $extra) $this->assertFalse(app(TypebotGateway::class)->ingest($this->envelope('JOYERIA',$extra)));
        $this->assertSame(0,WhatsAppBotSession::count());Http::assertNothingSent();
    }
    public function test_typebot_starts_only_after_opt_in_and_sends_numbered_menu()
    {
        $this->providers();$event=$this->enqueue($this->envelope());$this->process($event);
        $bot=WhatsAppBotSession::firstOrFail();$this->assertSame('active',$bot->state);$this->assertSame('typebot-session',$bot->context['typebot_id']);
        $this->assertSame('done',$event->fresh()->status);$this->assertNull(DB::table('whatsapp_bot_events')->value('payload'));
        Http::assertSent(function($r){return strpos($r->url(),'/startChat')!==false&&!isset($r['message']);});
        Http::assertSent(function($r){return isset($r['text'])&&$r['text']==="1. Catálogo\n2. Horarios"&&$r->hasHeader('Authorization','Bearer system-secret')&&$r->hasHeader('Idempotency-Key');});
        $this->process($event);Http::assertSentCount(3);
        $next=$this->enqueue($this->envelope('1',['id'=>'in-2']));$this->process($next);
        Http::assertSent(function($r){return strpos($r->url(),'/continueChat')!==false&&$r['message']['text']==='Catálogo';});
    }

    private function catalogFixture(): void
    {
        Schema::create('categorias',function(Blueprint $t) { $t->id();$t->string('cNombreCategoria'); });
        Schema::create('materiales',function(Blueprint $t) { $t->id();$t->string('cNombreMaterial'); });
        Schema::create('productos',function(Blueprint $t) {
            $t->id();$t->string('codigo_barras');$t->string('descripcion');$t->integer('id_categoria');$t->integer('id_material');
            $t->boolean('lActivo')->default(1);$t->integer('existencia')->default(2);$t->decimal('precio_venta',9,2);$t->decimal('precio_compra',9,2)->default(789.12);
        });
        DB::table('categorias')->insert(['id'=>1,'cNombreCategoria'=>'ANILLO']);
        DB::table('materiales')->insert([['id'=>1,'cNombreMaterial'=>'PLATA'],['id'=>2,'cNombreMaterial'=>'ORO']]);
        DB::table('productos')->insert(['id'=>1,'codigo_barras'=>'ABC123','descripcion'=>'Anillo de prueba','id_categoria'=>1,'id_material'=>1,'precio_venta'=>350]);
        config(['app.url'=>'https://joyeria.test']);
    }

    public function test_catalog_lookup_respects_public_availability_prices_and_opt_in()
    {
        $this->catalogFixture();$this->providers();
        $event=$this->enqueue($this->envelope('JOYERIA: CODIGO ABC123'));$this->process($event);
        $this->assertSame('done',$event->fresh()->status);
        Http::assertSent(function($r) { return isset($r['text']) && strpos($r['text'],'Material: PLATA')!==false && strpos($r['text'],'$350.00 MXN')!==false && strpos($r['text'],'https://joyeria.test/api/catalogoProductos?buscar=ABC123')!==false && strpos($r['text'],'789.12')===false; });
        Http::assertNotSent(function($r) { return strpos($r->url(),'typebot.test')!==false; });
        $lookup=app(\App\Services\WhatsAppCatalogService::class);
        DB::table('productos')->where('id',1)->update(['id_material'=>2]);
        $this->assertStringContainsString('Consultar con un asesor',$lookup->reply('ABC123'));
        DB::table('productos')->where('id',1)->update(['precio_venta'=>1]);
        $this->assertStringContainsString('Puede variar',$lookup->reply('ABC123'));
        DB::table('productos')->where('id',1)->update(['existencia'=>0]);
        $this->assertStringContainsString('No encontré',$lookup->reply('ABC123'));
        DB::table('productos')->where('id',1)->update(['existencia'=>2,'lActivo'=>0]);
        $this->assertStringContainsString('No encontré',$lookup->reply('ABC123'));
    }

    public function test_option_one_uses_custom_value_and_code_input_returns_catalog_information()
    {
        $this->catalogFixture(); Http::swap(new \Illuminate\Http\Client\Factory);
        $menu=['type'=>'choice input','items'=>[['content'=>'Consultar una pieza por código','value'=>'consulta']]];
        Http::fake(function($request) use($menu) {
            if (strpos($request->url(),'typebot.test')!==false) {
                $codeInput=isset($request['message']) && $request['message']['text']==='consulta';
                return Http::response(['sessionId'=>'typebot-session','messages'=>[['type'=>'text','content'=>['markdown'=>$codeInput?'Escribe el código de la pieza.':'Menú principal']]],
                    'input'=>$codeInput ? ['type'=>'text input','options'=>['variableId'=>\App\Services\WhatsAppCatalogService::CODE_VARIABLE,'labels'=>['placeholder'=>'Código de la pieza']]] : $menu]);
            }
            return Http::response(['status'=>'sent','id'=>'sent-'.substr(md5($request['text']),0,10)]);
        });
        foreach (['JOYERIA','1','ABC123'] as $i=>$text) $this->process($this->enqueue($this->envelope($text,['id'=>'step-'.$i])));
        $this->assertSame('active',WhatsAppBotSession::first()->state);
        $this->assertFalse(WhatsAppBotSession::first()->context['awaiting_product_code']);
        Http::assertSent(function($r) { return strpos($r->url(),'/continueChat')!==false && $r['message']['text']==='consulta' && $r['textBubbleContentFormat']==='richText'; });
        Http::assertSent(function($r) { return isset($r['text']) && strpos($r['text'],'Anillo de prueba')!==false; });
        $this->assertSame(3,WhatsAppBotEvent::where('status','done')->count());
        $this->process($this->enqueue($this->envelope('MENU',['id'=>'back-menu'])));
        Http::assertSent(function($r) { return strpos($r->url(),'/startChat')!==false && ($r['prefilledVariables']['catalogoUrl'] ?? '')==='https://joyeria.test/api/catalogoProductos'; });
    }

    public function test_processing_failure_records_safe_diagnostic_for_the_panel()
    {
        Http::swap(new \Illuminate\Http\Client\Factory);Http::fake(['*'=>Http::response(['secret'=>'not-for-panel'],404)]);
        $event=$this->enqueue($this->envelope());$this->process($event);
        $bot=WhatsAppBotSession::first();
        $this->assertSame('human',$bot->state);
        $this->assertStringContainsString('Typebot HTTP 404',$bot->context['last_error']);
        $this->assertStringNotContainsString('not-for-panel',json_encode($bot->context));
        Http::assertSentCount(1);
    }
    public function test_expiration_requires_fresh_activation()
    {
        $bot=WhatsAppBotSession::create(['session_id'=>self::SESSION,'chat_id'=>self::CHAT,'state'=>'active','last_activity_at'=>now()->subMinutes(31),'context'=>['typebot_id'=>'old']]);
        $this->process($this->enqueue($this->envelope('hola')));$this->assertSame('inactive',$bot->fresh()->state);Http::assertNothingSent();
    }
    public function test_human_pause_and_exclusion_cannot_be_overridden_by_customer()
    {
        $bot=WhatsAppBotSession::create(['session_id'=>self::SESSION,'chat_id'=>self::CHAT,'state'=>'active']);
        $this->process($this->enqueue($this->envelope('AGENTE')));$this->assertSame('human',$bot->fresh()->state);
        $this->assertFalse(app(TypebotGateway::class)->ingest($this->envelope('JOYERIA',['id'=>'again'])));
        $bot->refresh();app(TypebotGateway::class)->reset($bot,'excluded');
        $this->assertFalse(app(TypebotGateway::class)->ingest($this->envelope('JOYERIA',['id'=>'excluded'])));Http::assertNothingSent();
    }
    public function test_admin_pause_invalidates_already_queued_turn()
    {
        $event=$this->enqueue($this->envelope());$bot=WhatsAppBotSession::first();app(TypebotGateway::class)->reset($bot,'human');
        $this->process($event);$this->assertSame('ignored',$event->fresh()->status);Http::assertNothingSent();
    }
    public function test_phone_reply_pauses_but_bot_echo_does_not()
    {
        $bot=WhatsAppBotSession::create(['session_id'=>self::SESSION,'chat_id'=>self::CHAT,'state'=>'active','context'=>['sent_ids'=>['our-send']]]);
        $this->assertTrue(app(TypebotGateway::class)->ingest($this->envelope('bot reply',['id'=>'our-send','fromMe'=>true],['event'=>'message.sent'])));$this->assertSame('active',$bot->fresh()->state);
        $this->assertTrue(app(TypebotGateway::class)->ingest($this->envelope('te atiendo yo',['id'=>'phone-send','fromMe'=>true],['event'=>'message.sent'])));$this->assertSame('human',$bot->fresh()->state);Http::assertNothingSent();
    }
    public function test_exit_and_flow_end_return_to_silence()
    {
        $bot=WhatsAppBotSession::create(['session_id'=>self::SESSION,'chat_id'=>self::CHAT,'state'=>'active']);
        $this->process($this->enqueue($this->envelope('SALIR')));$this->assertSame('inactive',$bot->fresh()->state);Http::assertNothingSent();
        $this->providers(true);$this->process($this->enqueue($this->envelope('JOYERIA',['id'=>'new'])));$this->assertSame('inactive',$bot->fresh()->state);
    }
    public function test_provider_failure_pauses_without_retries_or_personal_logs()
    {
        Http::swap(new \Illuminate\Http\Client\Factory); Http::fake(['*'=>Http::response([],500)]);$event=$this->enqueue($this->envelope());$this->process($event);
        $this->assertSame('human',WhatsAppBotSession::first()->state);$this->assertSame('failed',$event->fresh()->status);Http::assertSentCount(1);
        $this->process($event);Http::assertSentCount(1);
    }
    public function test_disabled_bot_never_queues_and_old_bot_setting_does_not_enable_it()
    {
        HomepageSetting::setValue('wa_typebot_enabled','0');HomepageSetting::setValue('wa_bot_enabled','1');
        $this->webhook($this->envelope())->assertOk()->assertJson(['processed'=>false]);Queue::assertNothingPushed();Http::assertNothingSent();
    }
    public function test_untrusted_typebot_origins_and_unsupported_blocks_are_rejected()
    {
        foreach(['http://typebot.test','https://127.0.0.1','https://localhost','https://user:pass@typebot.test','https://typebot.test/path'] as $url) $this->assertFalse(TypebotClient::validHost($url));
        $this->assertTrue(TypebotClient::validHost('https://typebot.io'));
        $this->expectException(\RuntimeException::class);app(TypebotClient::class)->render(['messages'=>[['type'=>'image']], 'input'=>null]);
    }
    public function test_typebot_controls_require_whatsapp_permission()
    {
        $user=new \App\User;$user->forceFill(['id'=>99,'name'=>'No permission']);$user->setRelation('role',null);$this->actingAs($user);
        foreach(['/whatsapp/typebot','/whatsapp/typebot/state','/whatsapp/typebot/exclude','/whatsapp/typebot/webhook'] as $url) {
            if($url==='/whatsapp/typebot')$this->getJson($url)->assertStatus(403);else $this->postJson($url,[])->assertStatus(403);
        }
    }
    public function test_enabled_configuration_requires_complete_provider_and_secret()
    {
        $admin=new \App\User;$admin->forceFill(['id'=>1,'name'=>'Admin']);$this->actingAs($admin);
        config(['whatsapp_typebot.webhook_secret'=>'']);
        $this->postJson('/whatsapp/typebot',['enabled'=>'1','host'=>'https://typebot.test','public_id'=>'joyeria','trigger'=>'JOYERIA','timeout'=>30])->assertSessionHasErrors('enabled');
    }
    public function test_phone_reply_before_worker_starts_cancels_pending_bot_turn()
    {
        $event=$this->enqueue($this->envelope());
        $this->assertTrue(app(TypebotGateway::class)->ingest($this->envelope('Yo te atiendo',['id'=>'phone-send','fromMe'=>true],['event'=>'message.sent'])));
        $this->assertSame('human',WhatsAppBotSession::first()->state);
        $this->process($event);Http::assertNothingSent();$this->assertSame('ignored',$event->fresh()->status);
        $this->assertSame(1,WhatsAppBotEvent::count());
    }
    public function test_configuration_saves_disabled_and_panel_renders_without_external_requests()
    {
        $admin=new \App\User;$admin->forceFill(['id'=>1,'name'=>'Admin','email'=>'admin@test.local']);$this->actingAs($admin);
        $this->post('/whatsapp/typebot',['enabled'=>'0','host'=>'','public_id'=>'','trigger'=>'JOYERIA','timeout'=>30])->assertRedirect();
        $this->assertSame('0',HomepageSetting::getValue('wa_typebot_enabled'));
        $this->get('/whatsapp/typebot')->assertOk()->assertSee('Chatbot de la joyería')->assertSee('Aún no hay chats activados');
        Http::assertNothingSent();
    }
    public function test_real_database_queue_persists_job_even_when_default_queue_is_sync()
    {
        config(['queue.default'=>'sync']);
        $manager=new \Illuminate\Queue\QueueManager($this->app); (new \Illuminate\Queue\QueueServiceProvider($this->app))->registerConnectors($manager); Queue::swap($manager);
        $this->webhook($this->envelope())->assertOk()->assertJson(['processed'=>true]);
        $this->assertSame(1,DB::table('whatsapp_typebot_jobs')->where('queue','whatsapp-typebot')->count());
        Http::assertNothingSent();
    }
}

