<?php
namespace Tests\Feature;

use App\{User, Role, Permission, Producto, FacebookPublication, FacebookPublicationSetting, FacebookPublicationSlot};
use App\Services\{FacebookCatalog, FacebookPublisher};
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema, DB, Http};
use Tests\TestCase;

class FacebookPublicationsTest extends TestCase
{
    private $root;
    private $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'facebook_publications.page_id' => '123456', 'facebook_publications.page_token' => 'test-secret-do-not-persist',
            'facebook_publications.version' => 'v27.0', 'facebook_publications.allow_live' => false]);
        Carbon::setTestNow(Carbon::parse('2026-12-01 16:00:00', 'UTC')); // 10:00 CDMX
        Schema::create('homepage_settings',function(Blueprint $t) {$t->bigIncrements('id');$t->string('key')->unique();$t->text('value')->nullable();$t->timestamps();});
        foreach (['2014_10_12_000000_create_users_table.php', '2020_03_04_190205_create_productos_table.php', '2026_11_10_000005_create_producto_imagenes_table.php', '2026_12_01_000001_create_facebook_publications_tables.php'] as $file) require_once database_path('migrations/'.$file);
        (new \CreateUsersTable)->up();
        Schema::table('users', function (Blueprint $t) { $t->unsignedBigInteger('role_id')->nullable(); });
        (new \CreateProductosTable)->up();
        Schema::table('productos', function (Blueprint $t) {
            $t->string('img')->nullable(); $t->boolean('lActivo')->default(true);
            $t->integer('id_categoria')->nullable(); $t->integer('id_material')->nullable();
        });
        (new \CreateProductoImagenesTable)->up();
        foreach (['categorias' => 'cNombreCategoria', 'materiales' => 'cNombreMaterial'] as $table => $field) {
            Schema::create($table, function (Blueprint $t) use ($field) { $t->bigIncrements('id'); $t->string($field); $t->boolean('lActivo')->default(true); });
            DB::table($table)->insert(['id' => 1, $field => $table === 'categorias' ? 'ANILLO' : 'PLATA']);
        }
        Schema::create('roles', function (Blueprint $t) { $t->bigIncrements('id'); $t->string('slug'); $t->string('name'); $t->timestamps(); });
        Schema::create('permissions', function (Blueprint $t) { $t->bigIncrements('id'); $t->string('slug')->unique(); $t->string('name'); $t->string('description')->nullable(); $t->timestamps(); });
        Schema::create('permission_role', function (Blueprint $t) { $t->unsignedBigInteger('role_id'); $t->unsignedBigInteger('permission_id'); });
        Role::create(['name' => 'Administrador', 'slug' => 'admin']);
        (new \CreateFacebookPublicationsTables)->up();
        require_once database_path('migrations/2026_12_01_000002_add_multiple_products_to_facebook_publications.php');
        (new \AddMultipleProductsToFacebookPublications)->up();
        require_once database_path('migrations/2026_12_01_000003_add_facebook_post_template.php');
        (new \AddFacebookPostTemplate)->up();
        require_once database_path('migrations/2026_12_01_000004_add_facebook_slot_categories.php');
        (new \AddFacebookSlotCategories)->up();
        require_once database_path('migrations/2026_12_01_000005_add_facebook_manual_products.php');
        (new \AddFacebookManualProducts)->up();
        require_once database_path('migrations/2026_12_01_000006_create_facebook_message_templates.php');
        (new \CreateFacebookMessageTemplates)->up();
        require_once database_path('migrations/2026_12_02_000001_add_facebook_slot_materials.php');
        (new \AddFacebookSlotMaterials)->up();
        require_once database_path('migrations/2026_12_03_000001_add_facebook_automation.php');
        (new \AddFacebookAutomation)->up();
        require_once database_path('migrations/2026_12_03_000002_add_facebook_stories.php');
        (new \AddFacebookStories)->up();
        require_once database_path('migrations/2026_12_07_000001_create_facebook_editorial_calendar.php');
        (new \CreateFacebookEditorialCalendar)->up();
        require_once database_path('migrations/2026_12_07_000002_create_facebook_videos.php');
        (new \CreateFacebookVideos)->up();
        require_once database_path('migrations/2026_12_07_000003_add_automatic_facebook_reels.php');
        (new \AddAutomaticFacebookReels)->up();
        require_once database_path('migrations/2026_12_08_000001_add_facebook_selection_replacements.php');
        (new \AddFacebookSelectionReplacements)->up();
        require_once database_path('migrations/2026_12_08_000002_track_facebook_replacement_history.php');
        (new \TrackFacebookReplacementHistory)->up();
        require_once database_path('migrations/2026_12_10_000001_customize_facebook_calendar_days.php');
        (new \CustomizeFacebookCalendarDays)->up();
        // Existing tests also cover compatibility with the earlier single-template format.
        FacebookPublicationSetting::find(1)->update(['post_template'=>null]);
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => 'test']);
        $this->actingAs($this->admin);
        $this->root = storage_path('framework/testing/facebook-'.uniqid());
        mkdir($this->root.'/img/productos', 0777, true);
        mkdir($this->root.'/css');
        mkdir($this->root.'/js');
        foreach (['productos-styles.css','workspace.css'] as $css) file_put_contents($this->root.'/css/'.$css, '/* test */');
        foreach (['sidebar.js','pdf-layout.js'] as $js) file_put_contents($this->root.'/js/'.$js, '/* test */');
        $this->app->instance('path.public', $this->root);
        file_put_contents($this->root.'/img/productos/photo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aKS8AAAAASUVORK5CYII='));
        Http::fake();
    }

    protected function tearDown(): void
    {
        foreach(\App\FacebookVideo::all() as $video) {
            $directory=$video->directoryPath();
            if(is_dir($directory)) {foreach(glob($directory.'/*') ?: [] as $file) if(is_file($file)) unlink($file);rmdir($directory);}
        }
        foreach (Schema::hasColumn('facebook_publications','story_asset') ? FacebookPublication::whereNotNull('story_asset')->pluck('story_asset') : [] as $asset) {
            if (preg_match('/^[a-f0-9-]+\.jpg$/D',$asset)) {
                $path=storage_path('app/facebook-stories/'.$asset);
                if (is_file($path)) unlink($path);
            }
        }
        Carbon::setTestNow();
        parent::tearDown(); gc_collect_cycles();
        if ($this->root) {
            foreach (glob($this->root.'/img/productos/*') ?: [] as $file) unlink($file);
            foreach (glob($this->root.'/css/*') ?: [] as $file) unlink($file);
            rmdir($this->root.'/css');
            foreach (glob($this->root.'/js/*') ?: [] as $file) unlink($file);
            rmdir($this->root.'/js');
            rmdir($this->root.'/img/productos'); rmdir($this->root.'/img'); rmdir($this->root);
        }
    }

    private function product(array $extra = []): Producto
    {
        $product = new Producto;
        $product->forceFill(array_merge(['codigo_barras' => 'COL-'.uniqid(), 'descripcion' => 'Anillo de plata',
            'precio_compra' => 50, 'precio_venta' => 250, 'existencia' => 2, 'lActivo' => 1,
            'id_categoria' => 1, 'id_material' => 1, 'img' => 'photo.png'], $extra))->save();
        return $product;
    }

    private function preview(): FacebookPublication
    {
        return app(FacebookPublisher::class)->preview(FacebookPublicationSlot::findOrFail(1), $this->admin->id);
    }

    public function test_publications_include_real_references_and_configured_whatsapp_consultation()
    {
        \App\HomepageSetting::setValue('contact_phone','9994459061');
        \App\HomepageSetting::setValue('wa_typebot_trigger','COLIBRI');
        $this->product(['codigo_barras'=>'RQ07']);
        FacebookPublicationSetting::find(1)->update(['post_template'=>'Descubre la selección de {tienda}.','template'=>'{descripcion}']);
        $row=$this->preview();
        $this->assertStringNotContainsString('Referencias de esta selección:',$row->caption);
        $this->assertStringContainsString('https://wa.me/529994459061',$row->caption);
        $this->assertStringContainsString('Referencia: RQ07',$row->items->first()->caption);
        $this->assertStringContainsString(rawurlencode('COLIBRI: CODIGO RQ07'),$row->items->first()->caption);
        $this->assertSame('simulated',app(FacebookPublisher::class)->publishPreview($row->id,1,true)->status);
        Http::assertNothingSent();
    }

    public function test_calendar_creates_four_weeks_paused_and_can_preview_without_publishing()
    {
        $this->product();
        $this->post(route('facebook.calendar.store'),['slot_id'=>1,'start_date'=>'2026-12-07'])->assertSessionHasNoErrors();
        $plan=\App\FacebookEditorialPlan::firstOrFail();
        $this->assertFalse($plan->enabled);
        $this->assertCount(28,$plan->days);
        $this->assertCount(16,$plan->days->where('mode','auto'));
        $this->assertCount(12,$plan->days->where('mode','manual'));
        $this->get(route('facebook.calendar'))->assertOk()->assertSee('Cuatro semanas para conectar');
        $day=$plan->days->first();
        $this->post(route('facebook.calendar.preview',$day->id))->assertRedirect();
        $row=FacebookPublication::latest('id')->first();
        $this->assertEquals($day->id,$row->editorial_day_id);
        $this->assertStringContainsString('más recientemente',$row->caption);
        $this->assertSame('simulated',app(FacebookPublisher::class)->publishPreview($row->id,1,true)->status);
        Http::assertNothingSent();
    }

    public function test_day_format_switches_between_reel_and_normal_images_at_the_original_slot_time()
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 15:40:00','UTC'));
        for($i=0;$i<3;$i++) $p=$this->product();
        $this->firstPublished($p);config(['facebook_publications.allow_live'=>true]);FacebookPublicationSetting::find(1)->update(['enabled'=>true]);
        $plan=app(\App\Services\FacebookEditorialCalendar::class)->create(FacebookPublicationSlot::find(1),Carbon::parse('2026-12-07','America/Mexico_City'));
        $plan->update(['enabled'=>true,'video_count'=>3]);$day=$plan->days()->whereDate('date','2026-12-10')->first();
        $this->post(route('facebook.calendar.format',$day->id),['destination'=>'reel'])->assertSessionHasNoErrors();
        Carbon::setTestNow(Carbon::parse('2026-12-10 15:50:00','UTC'));
        $this->assertSame(1,app(\App\Services\FacebookReelScheduler::class)->prepare());
        $v=\App\FacebookVideo::firstOrFail();$this->assertSame('10:00',$v->scheduled_for->timezone('America/Mexico_City')->format('H:i'));
        $this->post(route('facebook.calendar.format',$day->id),['destination'=>'feed'])->assertSessionHasNoErrors();
        $this->assertSame('skipped',$v->publication->fresh()->status);
        Carbon::setTestNow(Carbon::parse('2026-12-10 16:00:00','UTC'));$this->live();
        $this->assertSame(1,app(FacebookPublisher::class)->dispatch());$this->assertSame(0,app(FacebookPublisher::class)->dispatch());
        $this->assertSame('published',FacebookPublication::where('occurrence_key','scheduled:1:2026-12-10:10:00')->first()->status);
        $this->assertSame(28,$plan->days()->count());
    }

    public function test_day_format_is_limited_to_two_options_and_preserves_the_original_calendar_controls()
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 15:00:00','UTC'));
        $plan=app(\App\Services\FacebookEditorialCalendar::class)->create(FacebookPublicationSlot::find(1),Carbon::parse('2026-12-07','America/Mexico_City'));
        $day=$plan->days()->whereDate('date','2026-12-10')->first();
        $this->get(route('facebook.calendar'))->assertOk()->assertSee('Qué publicar este día')->assertDontSee('Hora general del calendario')->assertDontSee('Hora personalizada');
        $this->postJson(route('facebook.calendar.format',$day->id),['destination'=>'both'])->assertStatus(422);
        $u=User::create(['name'=>'Sin permiso','email'=>'format-no@test.local','password'=>'test']);
        $this->actingAs($u)->postJson(route('facebook.calendar.format',$day->id),['destination'=>'reel'])->assertStatus(403);
        Http::assertNothingSent();
    }

    public function test_active_calendar_dispatches_catalog_days_once_and_keeps_manual_days_as_tasks()
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 16:00:00','UTC'));
        $product=$this->product();$this->firstPublished($product);
        $calendar=app(\App\Services\FacebookEditorialCalendar::class);
        $plan=$calendar->create(FacebookPublicationSlot::find(1),Carbon::parse('2026-12-07','America/Mexico_City'));
        $plan->update(['enabled'=>true]);FacebookPublicationSetting::find(1)->update(['enabled'=>true]);
        $this->fakeMulti();
        $this->assertSame(1,app(FacebookPublisher::class)->dispatch());
        $this->assertSame(0,app(FacebookPublisher::class)->dispatch());
        $row=FacebookPublication::where('origin','scheduled')->firstOrFail();
        $this->assertNotNull($row->editorial_day_id);$this->assertSame('published',$row->status);
        Http::assertSentCount(2);
        Carbon::setTestNow(Carbon::parse('2026-12-08 16:00:00','UTC'));
        $this->assertSame(0,app(FacebookPublisher::class)->dispatch());Http::assertSentCount(2);
        $this->assertSame([],app(\App\Services\FacebookAutomationReport::class)->alerts());
        $outside=$calendar->scheduledSlot(FacebookPublicationSlot::find(1),Carbon::parse('2027-01-04','America/Mexico_City'));
        $this->assertNull($outside->editorial_day_id);
        $this->assertTrue($outside->enabled);
    }

    public function test_calendar_activation_prevents_overlaps_and_sunday_publishes_stories()
    {
        Carbon::setTestNow(Carbon::parse('2026-12-13 16:00:00','UTC'));
        $this->storyPreview('story',1);
        $slot=FacebookPublicationSlot::find(1);$slot->update(['destination'=>'feed']);
        $this->firstPublished(Producto::first());
        $calendar=app(\App\Services\FacebookEditorialCalendar::class);
        $start=Carbon::parse('2026-12-07','America/Mexico_City');
        $plan=$calendar->create($slot,$start);$this->fakeStories();
        $this->post(route('facebook.calendar.state',$plan->id),['enabled'=>1])->assertSessionHasNoErrors();
        $this->assertTrue($plan->fresh()->enabled);
        $other=$calendar->create($slot,$start);
        $this->post(route('facebook.calendar.state',$other->id),['enabled'=>1])->assertSessionHasErrors('enabled');
        $this->assertFalse($other->fresh()->enabled);
        FacebookPublicationSetting::find(1)->update(['enabled'=>true]);
        $this->assertSame(1,app(FacebookPublisher::class)->dispatch());
        $row=FacebookPublication::where('origin','scheduled')->firstOrFail();
        $this->assertSame('story',$row->destination);$this->assertSame('published',$row->status);
        Http::assertSentCount(2);
    }

    private function live(array $body = ['id' => '98765', 'post_id' => '123456_98765'], int $status = 200): void
    {
        config(['facebook_publications.allow_live' => true]);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['graph.facebook.com/*' => Http::response($body, $status)]);
    }

    private function firstPublished(Producto $product): void
    {
        FacebookPublication::create(['occurrence_key' => 'first', 'origin' => 'manual', 'status' => 'published',
            'product_id' => $product->id, 'page_id' => '123456', 'published_at' => now()->subDays(2), 'facebook_id' => '123456_111']);
    }

    private function payload(): array
    {
        return ['enabled' => 0, 'show_price' => 1, 'new_days' => 7, 'recent_days' => 14,
            'template' => '{descripcion} {precio} {enlace}', 'slots' => [
                1 => ['time' => '10:00', 'rule' => 'newest', 'enabled' => 1, 'category_id' => null],
                2 => ['time' => '15:00', 'rule' => 'category', 'enabled' => 1, 'category_id' => 1],
                3 => ['time' => '19:00', 'rule' => 'unseen', 'enabled' => 0, 'category_id' => null],
            ]];
    }

    public function test_migration_defaults_and_admin_permissions()
    {
        $this->assertFalse(FacebookPublicationSetting::find(1)->enabled);
        $this->assertSame(['10:00','15:00','19:00'], FacebookPublicationSlot::orderBy('id')->pluck('time')->all());
        $this->assertFalse(FacebookPublicationSlot::find(3)->enabled);
        $this->assertSame(2, Role::first()->permissions()->count());
        $this->assertSame(0, app(FacebookPublisher::class)->dispatch());
        Http::assertNothingSent();
    }

    public function test_artisan_command_and_minute_schedule_are_registered_safely()
    {
        $this->artisan('facebook:dispatch')->expectsOutput('Publicaciones procesadas: 0')->assertExitCode(0);
        $event=collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->first(function ($event) {
            return strpos($event->command,'facebook:dispatch')!==false;
        });
        $this->assertNotNull($event);
        $this->assertSame('* * * * *',$event->expression);
        $this->assertSame('America/Mexico_City',$event->timezone);
        $this->assertTrue($event->withoutOverlapping);
        Http::assertNothingSent();
    }

    public function test_preview_renders_real_photo_and_catalogue_data_without_network()
    {
        $this->withoutExceptionHandling();
        $product = $this->product();
        $this->post(route('facebook.preview'), ['slot_id' => 1])->assertRedirect();
        $row = FacebookPublication::first();
        $this->assertEquals($product->id, $row->product_id);
        $this->assertStringContainsString('Precio: $250.00 MXN', $row->caption);
        $this->get(route('facebook.preview.show', $row->id))->assertOk()->assertSee('Anillo de plata')->assertSee('Simular envío');
        $this->get(route('facebook.preview.photo', $row->id))->assertOk()->assertHeader('Content-Type','image/png');
        $this->get(route('facebook.index'))->assertOk()->assertDontSee('test-secret-do-not-persist');
        Http::assertNothingSent();
    }

    public function test_additional_photo_fallback_and_invalid_images_are_excluded()
    {
        $this->product(['img' => 'missing.png']);
        $valid = $this->product(['img' => 'logo.jpg']);
        $valid->imagenesAdicionales()->create(['archivo' => 'photo.png']);
        $this->assertEquals($valid->id, $this->preview()->product_id);
        $valid->imagenesAdicionales()->delete();
        $this->assertSame('skipped', $this->preview()->status);
        file_put_contents($this->root.'/img/productos/bad.png', 'not an image');
        $this->product(['img' => 'bad.png']);
        $this->product(['img' => '../photo.png']);
        $this->assertSame('skipped', $this->preview()->status);
    }

    public function test_newest_uses_created_at_and_honors_stock_and_active_status()
    {
        $older = $this->product(['created_at' => now()->subDays(2)]);
        $newer = $this->product(['created_at' => now()->subDay()]);
        $legacy = $this->product(['created_at' => now()->subDays(40), 'updated_at' => now()]);
        $this->product(['existencia' => 0]);
        $this->product(['lActivo' => 0]);
        $this->assertEquals($newer->id, $this->preview()->product_id);
        $newer->delete(); $older->delete();
        $this->assertEquals($legacy->id, $this->preview()->product_id);
    }

    public function test_prices_below_ten_say_puede_variar_and_respect_hidden_prices()
    {
        $product=$this->product(['precio_venta'=>9.99]);
        $settings=FacebookPublicationSetting::find(1);
        $catalog=app(\App\Services\FacebookCatalog::class);
        $this->assertStringContainsString('Precio: Puede variar',$catalog->snapshot($product,$settings)['caption']);
        $this->assertStringNotContainsString('$9.99',$catalog->snapshot($product,$settings)['caption']);
        $product->precio_venta=10;
        $this->assertStringContainsString('Precio: $10.00 MXN',$catalog->snapshot($product,$settings)['caption']);
        $product->precio_venta=0;
        $settings->show_price=false;
        $this->assertStringNotContainsString('Puede variar',$catalog->snapshot($product,$settings)['caption']);
        Http::assertNothingSent();
    }

    public function test_daily_template_rotation_is_stable_and_snapshot_survives_next_day()
    {
        $this->product();
        $templates=\App\FacebookMessageTemplate::orderBy('id')->take(2)->pluck('id')->all();
        $slot=FacebookPublicationSlot::find(1); $slot->update(['template_ids'=>$templates]);
        $one=$this->preview(); $again=$this->preview();
        $this->assertEquals($one->message_template_id,$again->message_template_id);
        Carbon::setTestNow(now()->addDay());
        $next=$this->preview();
        $this->assertNotEquals($one->message_template_id,$next->message_template_id);
        // Simulate across midnight while the preview remains valid.
        $one->update(['expires_at'=>now()->addMinutes(15)]);
        $this->assertSame('simulated',app(FacebookPublisher::class)->publishPreview($one->id,$this->admin->id,true)->status);
        $data=$this->payload(); $data['slots'][1]['template_ids']=$templates;
        $this->post(route('facebook.save'),$data)->assertSessionHasNoErrors();
        $this->assertEquals($templates,FacebookPublicationSlot::find(1)->template_ids);
        Http::assertNothingSent();
    }

    public function test_smart_selection_uses_actual_sales_without_stockless_or_ambiguous_products()
    {
        Schema::create('ventas',function (Blueprint $t) { $t->id(); $t->timestamps(); });
        Schema::create('productos_vendidos',function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('id_venta'); $t->string('codigo_barras'); $t->decimal('cantidad',9,2); });
        DB::table('ventas')->insert(['id'=>1,'created_at'=>now(),'updated_at'=>now()]);
        $bestseller=$this->product(['created_at'=>now()->subDays(100)]);
        $stockless=$this->product(['existencia'=>0]);
        $others=[];
        for ($i=0;$i<12;$i++) $others[]=$this->product(['created_at'=>now()->subDays($i+1)]);
        foreach ([$bestseller,$stockless] as $p) DB::table('productos_vendidos')->insert(['id_venta'=>1,'codigo_barras'=>$p->codigo_barras,'cantidad'=>100]);
        FacebookPublicationSlot::find(1)->update(['rule'=>'smart','product_count'=>10]);
        $row=$this->preview(); $ids=$row->items->pluck('product_id')->all();
        $this->assertCount(10,$ids); $this->assertCount(10,array_unique($ids));
        $this->assertContains($bestseller->id,$ids); $this->assertNotContains($stockless->id,$ids);
        $this->assertContains($others[0]->id,$ids);
        $row->update(['status'=>'published','published_at'=>now()->subDay()]);
        $next=$this->preview();
        $this->assertCount(10,$next->items);
        $this->assertCount(3,array_diff($next->items->pluck('product_id')->all(),$ids));
        Http::assertNothingSent();
    }

    public function test_monitor_records_safe_health_and_weekly_summary_without_publishing()
    {
        $product=$this->product(); $this->firstPublished($product);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['graph.facebook.com/*'=>Http::response(['error'=>['code'=>190,'message'=>'private-secret']],400)]);
        $this->artisan('facebook:monitor')->assertExitCode(1);
        $payload=DB::table('facebook_automation_reports')->where('report_key','health')->value('payload');
        $this->assertStringNotContainsString('private-secret',$payload);
        $alerts=app(\App\Services\FacebookAutomationReport::class)->alerts();
        $this->assertStringContainsString('token',implode(' ',$alerts));
        $this->artisan('facebook:monitor --weekly')->assertExitCode(0);
        $this->artisan('facebook:monitor --weekly')->assertExitCode(0);
        $this->assertEquals(1,DB::table('facebook_automation_reports')->where('report_key','like','week:%')->count());
        $this->get(route('facebook.index'))->assertOk()->assertSee('Avisos y resumen semanal');
        Http::assertSentCount(1);
    }

    public function test_catalogue_rule_allows_all_categories_or_a_selected_category()
    {
        $this->product();
        $slot = FacebookPublicationSlot::find(2);
        $this->assertSame('draft', app(FacebookPublisher::class)->preview($slot, 1)->status);
        DB::table('categorias')->insert(['id' => 2, 'cNombreCategoria' => 'CADENA']);
        $slot->update(['category_id' => 2, 'category_ids' => [2]]);
        $this->assertSame('skipped', app(FacebookPublisher::class)->preview($slot->fresh(), 1)->status);
        $product = $this->product(['id_categoria' => 2]);
        $this->assertEquals($product->id, app(FacebookPublisher::class)->preview($slot->fresh(), 1)->product_id);
    }

    public function test_cooldown_prefers_other_eligible_products_and_can_fallback()
    {
        FacebookPublicationSlot::find(1)->update(['rule'=>'unseen']);
        $other = $this->product(['created_at' => now()->subDay()]);
        $recent = $this->product(); $this->firstPublished($recent);
        $this->assertEquals($other->id, $this->preview()->product_id);
        $other->update(['existencia' => 0]);
        $this->assertEquals($recent->id, $this->preview()->product_id);
    }

    public function test_unseen_rule_prefers_never_published_then_oldest_publication()
    {
        $never = $this->product();
        $old = $this->product(); $this->firstPublished($old);
        $slot = FacebookPublicationSlot::find(3);
        $this->assertEquals($never->id, app(FacebookPublisher::class)->preview($slot, 1)->product_id);
        $never->update(['existencia' => 0]);
        $this->assertEquals($old->id, app(FacebookPublisher::class)->preview($slot, 1)->product_id);
    }

    public function test_hidden_price_and_public_gold_policy()
    {
        $this->product();
        FacebookPublicationSetting::find(1)->update(['show_price' => false]);
        $this->assertStringNotContainsString('250', $this->preview()->caption);
        FacebookPublicationSetting::find(1)->update(['show_price' => true]);
        DB::table('materiales')->where('id',1)->update(['cNombreMaterial' => 'ORO']);
        $this->assertStringContainsString('Precio: consultar', $this->preview()->caption);
    }

    public function test_simulation_is_one_use_and_never_contacts_meta()
    {
        $this->product(); $row = $this->preview();
        $this->post(route('facebook.publish',$row->id), ['action' => 'simulate'])->assertRedirect();
        $this->assertSame('simulated', $row->fresh()->status);
        $this->postJson(route('facebook.publish',$row->id), ['action' => 'simulate'])->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_real_send_requires_server_gate_and_explicit_confirmation()
    {
        $this->product(); $row = $this->preview();
        $this->postJson(route('facebook.publish',$row->id), ['action'=>'live'])->assertStatus(422);
        $this->postJson(route('facebook.publish',$row->id), ['action'=>'live','confirmation'=>'PUBLICAR'])->assertStatus(422);
        $this->assertSame('draft',$row->fresh()->status); Http::assertNothingSent();
    }

    public function test_fake_meta_success_uses_one_multipart_photo_and_stores_only_ids()
    {
        $this->product(); $this->live(); $row = $this->preview();
        $this->post(route('facebook.publish',$row->id), ['action'=>'live','confirmation'=>'PUBLICAR'])->assertRedirect();
        $this->assertSame('published',$row->fresh()->status);
        $this->assertSame('123456_98765',$row->fresh()->facebook_id);
        $this->assertSame('98765',$row->fresh()->facebook_photo_id);
        Http::assertSentCount(1);
        Http::assertSent(function($request) { return $request->url()==='https://graph.facebook.com/v27.0/123456/photos' && $request->hasHeader('Authorization','Bearer test-secret-do-not-persist') && $request->hasFile('source') && strpos($request->url(),'test-secret')===false; });
        $this->assertStringNotContainsString('test-secret', FacebookPublication::first()->toJson());
        $this->postJson(route('facebook.publish',$row->id), ['action'=>'live','confirmation'=>'PUBLICAR'])->assertStatus(422);
        Http::assertSentCount(1);
    }

    public function test_availability_and_snapshot_are_rechecked_before_send()
    {
        $product = $this->product(); $this->live(); $row = $this->preview();
        $product->update(['existencia' => 0]);
        $this->assertSame('skipped', app(FacebookPublisher::class)->publishPreview($row->id,1,false)->status);
        $product->update(['existencia' => 2]); $row = $this->preview();
        $product->update(['precio_venta' => 300]);
        $this->assertSame('skipped', app(FacebookPublisher::class)->publishPreview($row->id,1,false)->status);
        Http::assertNothingSent();
    }

    public function test_meta_rejection_does_not_leak_error_body_or_token()
    {
        $this->product(); $this->live(['error'=>['code'=>190,'message'=>'test-secret-do-not-persist']],400);
        $row = app(FacebookPublisher::class)->publishPreview($this->preview()->id,1,false);
        $this->assertSame('failed',$row->status);
        $this->assertStringContainsString('190',$row->reason);
        $this->assertStringNotContainsString('test-secret',$row->toJson());
    }

    public function test_code_100_explains_unavailable_target_without_echoing_meta_message()
    {
        $this->product();
        $this->live(['error'=>['code'=>100,'error_subcode'=>33,'message'=>'Unsupported post request. Object with ID test-secret-do-not-persist cannot be loaded.']],400);
        $row=app(FacebookPublisher::class)->publishPreview($this->preview()->id,1,false);
        $this->assertSame('failed',$row->status);
        $this->assertStringContainsString('subcódigo 33',$row->reason);
        $this->assertStringContainsString('objeto de destino',$row->reason);
        $this->assertStringNotContainsString('test-secret',$row->toJson());
        $this->assertLessThanOrEqual(255,mb_strlen($row->reason));
    }

    public function test_read_only_check_works_with_publishing_disabled_and_uses_only_get()
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['graph.facebook.com/*'=>Http::response(['id'=>'123456'])]);
        $result=app(\App\Services\FacebookPhotoClient::class)->checkPage();
        $this->assertTrue($result['ok']);
        Http::assertSent(function($request) {
            return $request->method()==='GET' && strpos($request->url(),'https://graph.facebook.com/v27.0/me')===0
                && $request['fields']==='id' && $request->hasHeader('Authorization','Bearer test-secret-do-not-persist')
                && strpos($request->url(),'test-secret')===false;
        });
        Http::assertSentCount(1);
        $this->assertSame(0,FacebookPublication::count());
        $this->assertStringNotContainsString('test-secret',json_encode($result));
    }

    public function test_read_only_check_detects_wrong_identity_and_never_prints_response()
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['graph.facebook.com/*'=>Http::response(['id'=>'654321','name'=>'test-secret-do-not-persist'])]);
        $this->artisan('facebook:check')->expectsOutput('El token identifica otra página o un usuario. Obtén el token de la misma página indicada en FACEBOOK_PAGE_ID.')->assertExitCode(1);
        Http::assertSentCount(1);
    }

    public function test_read_only_check_hides_invalid_token_errors_and_connection_details()
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['graph.facebook.com/*'=>Http::response(['error'=>['code'=>190,'error_subcode'=>463,'message'=>'test-secret-do-not-persist']],400)]);
        $result=app(\App\Services\FacebookPhotoClient::class)->checkPage();
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('subcódigo 463',$result['message']);
        $this->assertStringNotContainsString('test-secret',json_encode($result));
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function() { throw new \RuntimeException('test-secret-do-not-persist'); });
        $result=app(\App\Services\FacebookPhotoClient::class)->checkPage();
        $this->assertFalse($result['ok']);
        $this->assertStringNotContainsString('test-secret',json_encode($result));
    }

    public function test_ambiguous_results_do_not_block_new_publications_but_same_attempt_cannot_repeat()
    {
        $this->product(); $this->live(['error'=>['message'=>'test-secret-do-not-persist']],503);
        $row = app(FacebookPublisher::class)->publishPreview($this->preview()->id,1,false);
        $this->assertSame('uncertain',$row->status);
        $this->assertStringNotContainsString('test-secret',$row->toJson());
        $next = $this->preview();
        $this->post(route('facebook.publish',$next->id), ['action'=>'live','confirmation'=>'PUBLICAR'])->assertRedirect();
        $this->assertSame('uncertain',$next->fresh()->status);
        $this->postJson(route('facebook.publish',$row->id), ['action'=>'live','confirmation'=>'PUBLICAR'])->assertStatus(422);
        Http::assertSentCount(2);
        $this->postJson(route('facebook.review',$row->id), ['result'=>'not_published','confirmed'=>1])->assertStatus(422);
        Carbon::setTestNow(now()->addMinutes(3));
        $this->post(route('facebook.review',$row->id), ['result'=>'not_published','confirmed'=>1])->assertRedirect();
        $this->assertSame('not_published',$row->fresh()->status);
        Http::assertSentCount(2);
    }

    public function test_connection_exception_remains_uncertain_without_leaking_exception()
    {
        $this->product(); $this->live();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function () { throw new \RuntimeException('token=test-secret-do-not-persist'); });
        $row = app(FacebookPublisher::class)->publishPreview($this->preview()->id,1,false);
        $this->assertSame('uncertain',$row->status);
        $this->assertStringNotContainsString('test-secret',$row->toJson());
    }

    public function test_dispatch_allows_new_time_same_day_without_repeating_the_same_occurrence()
    {
        $product = $this->product(); $this->firstPublished($product); $this->live();
        FacebookPublicationSetting::find(1)->update(['enabled'=>true]);
        $this->assertSame(1,app(FacebookPublisher::class)->dispatch());
        $this->assertSame(0,app(FacebookPublisher::class)->dispatch());
        FacebookPublicationSlot::find(1)->update(['time'=>'11:00']);
        Carbon::setTestNow(now()->addHour());
        $this->assertSame(1,app(FacebookPublisher::class)->dispatch());
        $this->assertSame(0,app(FacebookPublisher::class)->dispatch());
        Http::assertSentCount(2);
        $this->assertSame(2,FacebookPublication::where('origin','scheduled')->count());
        $this->assertSame(['scheduled:1:2026-12-01:10:00','scheduled:1:2026-12-01:11:00'],FacebookPublication::where('origin','scheduled')->orderBy('id')->pluck('occurrence_key')->all());
    }

    public function test_legacy_daily_occurrence_blocks_same_minute_but_allows_a_later_time()
    {
        $product=$this->product(); $this->firstPublished($product); $this->live();
        FacebookPublicationSetting::find(1)->update(['enabled'=>true]);
        $legacy=FacebookPublication::create(['occurrence_key'=>'scheduled:1:2026-12-01','origin'=>'scheduled','status'=>'published','slot_id'=>1,'created_at'=>now()]);
        $this->assertSame(0,app(FacebookPublisher::class)->dispatch());
        Http::assertNothingSent();
        FacebookPublicationSlot::find(1)->update(['time'=>'11:00']); Carbon::setTestNow(now()->addHour());
        $this->assertSame(1,app(FacebookPublisher::class)->dispatch());
        $this->assertSame(0,app(FacebookPublisher::class)->dispatch());
        $this->assertNotNull($legacy->fresh()); Http::assertSentCount(1);
    }

    public function test_dispatch_does_not_replay_missed_times_or_publish_before_first_manual()
    {
        $this->product(); $this->live(); FacebookPublicationSetting::find(1)->update(['enabled'=>true]);
        $this->assertSame(0,app(FacebookPublisher::class)->dispatch());
        $this->assertStringContainsString('primera publicación',FacebookPublication::first()->reason);
        Carbon::setTestNow(now()->addMinutes(3));
        app(FacebookPublisher::class)->dispatch();
        $this->assertSame(1,FacebookPublication::count()); Http::assertNothingSent();
    }

    public function test_missing_candidates_are_recorded_as_skip_once()
    {
        $product=$this->product(['existencia'=>0]); $this->firstPublished($product); $this->live();
        FacebookPublicationSetting::find(1)->update(['enabled'=>true]);
        app(FacebookPublisher::class)->dispatch(); app(FacebookPublisher::class)->dispatch();
        $this->assertSame(1,FacebookPublication::where('status','skipped')->count()); Http::assertNothingSent();
    }

    public function test_permissions_protect_settings_preview_publish_photo_and_review()
    {
        $this->product(); $row=$this->preview();
        $user=User::create(['name'=>'Otro','email'=>'other@test.local','password'=>'test']); $this->actingAs($user);
        $this->getJson(route('facebook.index'))->assertStatus(403);
        $this->postJson(route('facebook.save'),$this->payload())->assertStatus(403);
        $this->postJson(route('facebook.preview'),['slot_id'=>1])->assertStatus(403);
        $this->getJson(route('facebook.preview.photo',$row->id))->assertStatus(403);
        $this->postJson(route('facebook.publish',$row->id),['action'=>'simulate'])->assertStatus(403);
        $this->postJson(route('facebook.review',$row->id),['result'=>'not_published','confirmed'=>1])->assertStatus(403);
        $role=Role::create(['name'=>'Editor','slug'=>'editor']);
        $role->permissions()->attach(Permission::where('slug','manage_facebook')->value('id')); $user->role_id=$role->id; $user->save(); $this->actingAs($user->fresh());
        $this->getJson(route('facebook.preview.photo',$row->id))->assertStatus(403);
        $this->postJson(route('facebook.publish',$row->id),['action'=>'simulate'])->assertStatus(403);
    }

    public function test_configuration_validation_and_activation_gate()
    {
        $data=$this->payload(); $this->post(route('facebook.save'),$data)->assertRedirect();
        $data['template']='{descripcion} {inventado}';
        $this->postJson(route('facebook.save'),$data)->assertStatus(422);
        $data=$this->payload(); $data['enabled']=1;
        $this->postJson(route('facebook.save'),$data)->assertStatus(422);
        $product=$this->product(); $this->firstPublished($product); $this->live();
        $this->post(route('facebook.save'),$data)->assertRedirect();
        $this->assertTrue(FacebookPublicationSetting::find(1)->enabled); Http::assertNothingSent();
    }

    public function test_competing_dispatch_during_meta_request_cannot_send_again()
    {
        $product=$this->product(); $this->firstPublished($product); $this->live();
        FacebookPublicationSetting::find(1)->update(['enabled'=>true]);
        $second=$this->preview();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function () use ($second) {
            // At the external boundary the reservation must already be durable.
            $this->assertSame(1,FacebookPublication::where('status','uncertain')->count());
            $this->assertSame(0,app(FacebookPublisher::class)->dispatch());
            try {
                app(FacebookPublisher::class)->publishPreview($second->id,1,false);
                $this->fail('Competing send should be blocked');
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->assertSame('draft',$second->fresh()->status);
            }
            return Http::response(['id'=>'98765','post_id'=>'123456_98765']);
        });
        $this->assertSame(1,app(FacebookPublisher::class)->dispatch());
        Http::assertSentCount(1);
        $this->assertSame(0,FacebookPublication::where('status','uncertain')->count());
    }

    public function test_second_preview_of_identical_content_can_be_published_without_waiting()
    {
        $this->product(); $this->live(); $one=$this->preview(); $two=$this->preview();
        app(FacebookPublisher::class)->publishPreview($one->id,1,false);
        $this->post(route('facebook.publish',$two->id),['action'=>'live','confirmation'=>'PUBLICAR'])->assertRedirect();
        $this->assertSame('published',$two->fresh()->status);
        Http::assertSentCount(2);
    }

    public function test_expired_preview_or_changed_photo_or_rule_never_sends()
    {
        $product=$this->product(); $this->live(); $row=$this->preview();
        $row->update(['expires_at'=>now()->subMinute()]);
        $this->postJson(route('facebook.publish',$row->id),['action'=>'live','confirmation'=>'PUBLICAR'])->assertStatus(422);
        $row=$this->preview();
        file_put_contents($this->root.'/img/productos/photo.png', 'broken');
        $this->assertSame('skipped',app(FacebookPublisher::class)->publishPreview($row->id,1,false)->status);
        Http::assertNothingSent();
    }

    public function test_success_without_valid_meta_id_remains_uncertain_and_review_can_confirm_id()
    {
        $this->product(); $this->live(['success'=>true]);
        $row=app(FacebookPublisher::class)->publishPreview($this->preview()->id,1,false);
        $this->assertSame('uncertain',$row->status);
        Carbon::setTestNow(now()->addMinutes(3));
        $this->post(route('facebook.review',$row->id),['result'=>'published','facebook_id'=>'123456_98765','confirmed'=>1])->assertRedirect();
        $this->assertSame('published',$row->fresh()->status);
        $this->assertSame('123456_98765',$row->fresh()->facebook_id);
        Http::assertSentCount(1);
    }

    public function test_changing_page_requires_a_manual_publication_for_the_new_destination()
    {
        $product=$this->product(); $this->firstPublished($product); $this->live();
        config(['facebook_publications.page_id'=>'654321']);
        FacebookPublicationSetting::find(1)->update(['enabled'=>true]);
        $this->assertSame(0,app(FacebookPublisher::class)->dispatch());
        $this->assertStringContainsString('primera publicación',FacebookPublication::where('status','skipped')->first()->reason);
        Http::assertNothingSent();
    }

    public function test_migration_rollback_preserves_catalogue_and_unrelated_permissions()
    {
        $product=$this->product(); Permission::create(['slug'=>'other','name'=>'Otro']);
        // This test isolates the original rollback; old SQLite needs DBAL for DROP COLUMN.
        Schema::drop('facebook_publication_items');
        (new \CreateFacebookPublicationsTables)->down();
        $this->assertSame($product->id,Producto::first()->id);
        $this->assertSame('other',Permission::first()->slug);
        $this->assertFalse(Schema::hasTable('facebook_publications'));
    }

    private function multiPreview(int $count=3): FacebookPublication
    {
        FacebookPublicationSlot::find(1)->update(['product_count'=>$count]);
        return $this->preview();
    }

    private function storyPreview(string $destination='story', int $count=2): FacebookPublication
    {
        $this->assertTrue(app(\App\Services\FacebookStoryImage::class)->available());
        $image=imagecreatetruecolor(120,180); imagefill($image,0,0,imagecolorallocate($image,230,210,180));
        imagepng($image,$this->root.'/img/productos/photo.png'); imagedestroy($image);
        for ($i=0;$i<$count;$i++) $this->product(['descripcion'=>'Pieza de prueba '.$i]);
        FacebookPublicationSlot::find(1)->update(['destination'=>$destination,'story_count'=>$count,'product_count'=>$count]);
        return $this->preview();
    }

    private function fakeStories(?callable $extra=null): void
    {
        config(['facebook_publications.allow_live'=>true]);
        Http::swap(new \Illuminate\Http\Client\Factory);
        $uploads=0; $stories=0;
        Http::fake(function ($request) use (&$uploads,&$stories,$extra) {
            if (substr($request->url(),-7)==='/photos') $uploads++;
            if (substr($request->url(),-14)==='/photo_stories') $stories++;
            if ($extra && ($response=$extra($request,$uploads,$stories))) return $response;
            if (substr($request->url(),-14)==='/photo_stories') return Http::response(['success'=>true,'post_id'=>'123456_'.(80000+$stories)]);
            return Http::response(['id'=>substr($request->url(),-7)==='/photos' ? (string)(90000+$uploads) : '123456_99000']);
        });
    }

    public function test_story_preview_shows_exact_vertical_assets_and_simulates_without_meta()
    {
        $row=$this->storyPreview();
        $this->assertSame('draft',$row->status);
        $this->assertSame('story',$row->destination);
        $this->assertEquals(1,$row->deliveries()->count());
        $path=app(\App\Services\FacebookStoryImage::class)->path($row);
        $this->assertEquals([1080,1920],array_slice(getimagesize($path),0,2));
        $this->get(route('facebook.preview.show',$row->id))->assertOk()->assertSee('2 historia(s) independientes');
        $this->get(route('facebook.preview.photo',$row->id))->assertOk()->assertHeader('content-type','image/jpeg');
        $this->get(route('facebook.preview.photo',['id'=>$row->id,'item'=>999]))->assertNotFound();
        $simulated=app(FacebookPublisher::class)->publishPreview($row->id,1,true);
        $this->assertSame('simulated',$simulated->status);
        $this->assertSame('simulated',$simulated->deliveries->first()->status);
        $this->assertNull($simulated->facebook_id);
        Http::assertNothingSent();
    }

    public function test_feed_and_stories_use_independent_uploads_and_cannot_resend_the_bundle()
    {
        $row=$this->storyPreview('both'); $this->fakeStories();
        $result=app(FacebookPublisher::class)->publishPreview($row->id,1,false);
        $this->assertSame('published',$result->status);
        $this->assertSame('123456_99000',$result->facebook_id);
        $this->assertEquals(['published','published'],$result->deliveries->pluck('status')->all());
        $this->assertEquals(['123456_80001','123456_80002'],$result->deliveries->pluck('facebook_id')->all());
        Http::assertSentCount(7);
        $requests=Http::recorded(function () { return true; });
        $storyRequests=$requests->filter(function ($pair) { return substr($pair[0]->url(),-14)==='/photo_stories'; })->values();
        $this->assertSame('90003',$storyRequests[0][0]['photo_id']);
        $this->assertSame('90004',$storyRequests[1][0]['photo_id']);
        $this->post(route('facebook.publish',$row->id),['action'=>'simulate'])->assertSessionHasErrors('preview');
        Http::assertSentCount(7);
        $this->get(route('facebook.history'))->assertRedirect();
    }

    public function test_uncertain_story_stops_the_remaining_deliveries_and_preserves_confirmed_ids()
    {
        $row=$this->storyPreview('story',3);
        $this->fakeStories(function ($request,$uploads,$stories) {
            if (substr($request->url(),-14)==='/photo_stories' && $stories===2) return Http::response([],503);
        });
        $result=app(FacebookPublisher::class)->publishPreview($row->id,1,false);
        $this->assertSame('published',$result->status);
        $this->assertSame('123456_80001',$result->facebook_id);
        $this->assertEquals(['uncertain','skipped'],$result->deliveries->pluck('status')->all());
        $this->assertNotNull($result->deliveries->first()->facebook_photo_id);
        $this->assertNull($result->deliveries->first()->facebook_id);
        Http::assertSentCount(4);
    }

    public function test_preview_can_publish_feed_and_stories_separately_in_either_order()
    {
        foreach (['feed','story'] as $firstTarget) {
            $row=$this->storyPreview('both'); $this->fakeStories();
            $this->post(route('facebook.publish',$row->id),['action'=>'live','confirmation'=>'PUBLICAR','target'=>$firstTarget])->assertSessionHasNoErrors();
            $row=$row->fresh();
            $this->assertSame($firstTarget === 'feed' ? 'published' : 'draft',$row->status);
            $this->assertEquals(array_fill(0,2,$firstTarget === 'story' ? 'published' : 'draft'),$row->deliveries->pluck('status')->all());
            Http::assertSentCount($firstTarget === 'feed' ? 3 : 4);
            $this->get(route('facebook.preview.show',$row->id))->assertOk()->assertSee($firstTarget === 'feed' ? 'Solo historias' : 'Solo publicación');
            $other=$firstTarget === 'feed' ? 'story' : 'feed';
            $this->post(route('facebook.publish',$row->id),['action'=>'live','confirmation'=>'PUBLICAR','target'=>$other])->assertSessionHasNoErrors();
            $this->assertSame('published',$row->fresh()->status);
            $this->assertEquals(['published','published'],$row->fresh()->deliveries->pluck('status')->all());
            Http::assertSentCount(7);
            $this->post(route('facebook.publish',$row->id),['action'=>'live','confirmation'=>'PUBLICAR','target'=>$firstTarget])->assertSessionHasErrors('preview');
            Http::assertSentCount(7);
        }
    }

    public function test_targeted_simulation_preserves_other_destinations_and_rejects_unprepared_target()
    {
        $row=$this->storyPreview('both');
        $this->post(route('facebook.publish',$row->id),['action'=>'simulate','target'=>'story'])->assertSessionHasNoErrors();
        $this->assertSame('draft',$row->fresh()->status);
        $this->assertEquals(['simulated','simulated'],$row->fresh()->deliveries->pluck('status')->all());
        $this->get(route('facebook.preview.show',$row->id))->assertOk()->assertSee('Solo publicación')->assertDontSee('name="target" value="both"',false);
        $this->post(route('facebook.publish',$row->id),['action'=>'simulate','target'=>'feed'])->assertSessionHasNoErrors();
        $this->assertSame('simulated',$row->fresh()->status);
        FacebookPublicationSlot::find(1)->update(['destination'=>'feed']);
        $feed=$this->preview();
        $this->post(route('facebook.publish',$feed->id),['action'=>'simulate','target'=>'story'])->assertSessionHasErrors('preview');
        $this->assertSame('draft',$feed->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_story_stock_is_rechecked_after_upload_and_scheduled_occurrence_runs_once()
    {
        $row=$this->storyPreview('story',1);
        $product=Producto::find($row->product_id);
        $this->fakeStories(function ($request) use ($product) {
            if (substr($request->url(),-7)==='/photos') $product->update(['existencia'=>0]);
        });
        $this->assertSame('skipped',app(FacebookPublisher::class)->publishPreview($row->id,1,false)->status);
        Http::assertSentCount(1);
        $product->update(['existencia'=>2]); $this->firstPublished($product);
        FacebookPublicationSetting::find(1)->update(['enabled'=>true]);
        $this->fakeStories();
        $this->assertSame(1,app(FacebookPublisher::class)->dispatch());
        $this->assertSame(0,app(FacebookPublisher::class)->dispatch());
        Http::assertSentCount(2);
        $this->assertSame('published',FacebookPublication::where('origin','scheduled')->first()->status);
    }

    private function fakeMulti(?callable $extra=null): void
    {
        config(['facebook_publications.allow_live'=>true]);
        Http::swap(new \Illuminate\Http\Client\Factory);
        $uploads=0;
        Http::fake(function($request) use (&$uploads,$extra) {
            $isPhoto=strpos($request->url(),'/photos')!==false;
            if ($isPhoto) $uploads++;
            if ($extra && ($response=$extra($request,$uploads))) return $response;
            return Http::response($isPhoto ? ['id'=>(string)(90000+$uploads)] : ['id'=>'123456_99000']);
        });
    }

    public function test_multiple_product_count_is_editable_and_validated()
    {
        $data=$this->payload(); $data['slots'][1]['product_count']=3;
        $this->post(route('facebook.save'),$data)->assertRedirect();
        $this->assertEquals(3,FacebookPublicationSlot::find(1)->product_count);
        foreach ([0,21,'abc'] as $count) {
            $data['slots'][1]['product_count']=$count;
            $this->postJson(route('facebook.save'),$data)->assertStatus(422);
        }
        Http::assertNothingSent();
    }

    public function test_multi_preview_lists_each_product_and_protects_item_photos()
    {
        $this->product(['descripcion'=>'Anillo uno']); $this->product(['descripcion'=>'Cadena dos']);
        $row=$this->multiPreview();
        $this->assertCount(2,$row->items);
        $this->assertStringContainsString('Pieza 1',$row->caption);
        $this->assertStringContainsString('Pieza 2',$row->caption);
        $this->get(route('facebook.preview.show',$row->id))->assertOk()->assertSee('Anillo uno')->assertSee('Cadena dos')->assertSee('2 producto(s)');
        foreach ($row->items as $item) $this->get(route('facebook.preview.photo',['id'=>$row->id,'item'=>$item->id]))->assertOk();
        $other=$this->multiPreview();
        $this->get(route('facebook.preview.photo',['id'=>$row->id,'item'=>$other->items->first()->id]))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_multiple_products_publish_as_unpublished_uploads_then_one_feed_post()
    {
        $this->product(['descripcion'=>'Anillo uno']); $this->product(['descripcion'=>'Cadena dos']);
        $row=$this->multiPreview(2); $this->fakeMulti();
        $published=app(FacebookPublisher::class)->publishPreview($row->id,1,false);
        $this->assertSame('published',$published->status);
        $this->assertSame('123456_99000',$published->facebook_id);
        $this->assertSame(['90001','90002'],$published->items->pluck('facebook_photo_id')->all());
        Http::assertSentCount(3);
        $requests=Http::recorded(function() { return true; });
        foreach ([0,1] as $index) {
            $this->assertSame('false',collect($requests[$index][0]->data())->firstWhere('name','published')['contents']);
            $this->assertTrue($requests[$index][0]->hasFile('source'));
            $this->assertStringContainsString('/123456/photos',$requests[$index][0]->url());
        }
        $feed=$requests[2][0];
        $this->assertSame('https://graph.facebook.com/v27.0/123456/feed',$feed->url());
        $this->assertSame([['media_fbid'=>'90001'],['media_fbid'=>'90002']],json_decode($feed['attached_media'],true));
        $this->assertSame($row->caption,$feed['message']);
        $this->assertStringNotContainsString('test-secret',$published->toJson());
    }

    public function test_multi_simulation_has_no_network_or_fake_facebook_ids()
    {
        $this->product(); $this->product(); $row=$this->multiPreview(2);
        $simulated=app(FacebookPublisher::class)->publishPreview($row->id,1,true);
        $this->assertSame('simulated',$simulated->status);
        $this->assertNull($simulated->facebook_id);
        $this->assertSame([null,null],$simulated->items->pluck('facebook_photo_id')->all());
        Http::assertNothingSent();
    }

    public function test_change_to_any_member_omits_entire_group_before_upload()
    {
        $product=$this->product(); $this->product(); $row=$this->multiPreview(2); $this->fakeMulti();
        $product->update(['existencia'=>0]);
        $result=app(FacebookPublisher::class)->publishPreview($row->id,1,false);
        $this->assertSame('skipped',$result->status); Http::assertNothingSent();
    }

    public function test_stock_is_rechecked_after_uploads_before_creating_public_post()
    {
        $product=$this->product(); $this->product(); $row=$this->multiPreview(2);
        $this->fakeMulti(function($request,$uploads) use($product) {
            if ($uploads===2 && strpos($request->url(),'/photos')!==false) $product->update(['existencia'=>0]);
        });
        $result=app(FacebookPublisher::class)->publishPreview($row->id,1,false);
        $this->assertSame('skipped',$result->status);
        $this->assertSame(['90001','90002'],$result->items->pluck('facebook_photo_id')->all());
        Http::assertSentCount(2);
        Http::assertNotSent(function($request) { return strpos($request->url(),'/feed')!==false; });
    }

    public function test_rejected_upload_does_not_publish_partial_group_or_retry()
    {
        $this->product(); $this->product(); $row=$this->multiPreview(2);
        $this->fakeMulti(function($request,$uploads) {
            if ($uploads===2) return Http::response(['error'=>['code'=>200,'message'=>'test-secret-do-not-persist']],403);
        });
        $result=app(FacebookPublisher::class)->publishPreview($row->id,1,false);
        $this->assertSame('failed',$result->status);
        $this->assertSame(['90001',null],$result->items->pluck('facebook_photo_id')->all());
        $this->assertStringNotContainsString('test-secret',$result->toJson());
        Http::assertSentCount(2);
        $this->postJson(route('facebook.publish',$row->id),['action'=>'live','confirmation'=>'PUBLICAR'])->assertStatus(422);
        Http::assertSentCount(2);
    }

    public function test_uncertain_group_feed_is_not_retried_and_review_waits_for_full_upload_window()
    {
        $this->product(); $this->product(); $row=$this->multiPreview(2);
        $this->fakeMulti(function($request) {
            if (strpos($request->url(),'/feed')!==false) return Http::response([],503);
        });
        $result=app(FacebookPublisher::class)->publishPreview($row->id,1,false);
        $this->assertSame('uncertain',$result->status);
        Http::assertSentCount(3);
        Carbon::setTestNow(now()->addMinutes(3));
        $this->postJson(route('facebook.review',$row->id),['result'=>'not_published','confirmed'=>1])->assertStatus(422);
        Carbon::setTestNow(now()->addMinutes(6));
        $this->post(route('facebook.review',$row->id),['result'=>'published','facebook_id'=>'123456_99000','confirmed'=>1])->assertRedirect();
        $this->assertSame('published',$row->fresh()->status); Http::assertSentCount(3);
    }

    public function test_upload_connection_failure_keeps_confirmed_photo_ids_and_blocks_new_sends()
    {
        $this->product(); $this->product(); $row=$this->multiPreview(2);
        $this->fakeMulti(function($request,$uploads) {
            if ($uploads===2) throw new \RuntimeException('test-secret-do-not-persist');
        });
        $result=app(FacebookPublisher::class)->publishPreview($row->id,1,false);
        $this->assertSame('uncertain',$result->status);
        $this->assertSame(['90001',null],$result->items->pluck('facebook_photo_id')->all());
        $this->assertStringNotContainsString('test-secret',$result->toJson());
        $other=$this->product(); $next=$this->multiPreview(1);
        $this->postJson(route('facebook.publish',$next->id),['action'=>'live','confirmation'=>'PUBLICAR'])->assertStatus(422);
    }

    public function test_every_member_of_published_group_counts_for_cooldown()
    {
        $alternative=$this->product(['created_at'=>now()->subDays(2)]);
        $this->product(); $this->product();
        $row=$this->multiPreview(2); $this->fakeMulti();
        app(FacebookPublisher::class)->publishPreview($row->id,1,false);
        FacebookPublicationSlot::find(1)->update(['rule'=>'unseen']);
        $next=$this->multiPreview(1);
        $this->assertEquals($alternative->id,$next->product_id);
    }

    public function test_multi_caption_length_is_bounded_and_falls_back_to_available_count()
    {
        FacebookPublicationSetting::find(1)->update(['template'=>str_repeat('Texto ',320).'{descripcion}']);
        for ($index=0;$index<5;$index++) $this->product(['descripcion'=>'Pieza '.$index]);
        $row=$this->multiPreview(10);
        $this->assertLessThanOrEqual(6000,mb_strlen($row->caption));
        $this->assertCount(3,$row->items);
        Http::assertNothingSent();
    }

    public function test_local_demo_seeder_refuses_non_local_environments()
    {
        require_once database_path('seeds/FacebookLocalDemoSeeder.php');
        app()->instance('env','production');
        $this->expectException(\RuntimeException::class);
        (new \FacebookLocalDemoSeeder)->run();
    }

    public function test_general_post_text_is_separate_from_individual_photo_descriptions()
    {
        FacebookPublicationSetting::find(1)->update(['post_template'=>'✨ Descubre tu favorita en {tienda}. {cantidad} piezas. 💛 {catalogo}']);
        $this->product(['descripcion'=>'Anillo de plata']); $this->product(['descripcion'=>'Cadena de plata']);
        $row=$this->multiPreview(2); $this->fakeMulti();
        $this->assertStringContainsString('2 piezas',$row->caption);
        $this->assertStringNotContainsString('Anillo de plata',$row->caption);
        $this->assertStringNotContainsString('Cadena de plata',$row->caption);
        $this->assertStringNotContainsString('Precio:',$row->caption);
        $this->get(route('facebook.preview.show',$row->id))->assertOk()->assertSee('Texto principal de la publicación')->assertSee('¿Te gustó esta pieza?');
        app(FacebookPublisher::class)->publishPreview($row->id,1,false);
        $requests=Http::recorded(null)->values();
        $this->assertStringContainsString('Cadena de plata',collect($requests[0][0]->data())->firstWhere('name','caption')['contents']);
        $this->assertStringContainsString('Anillo de plata',collect($requests[1][0]->data())->firstWhere('name','caption')['contents']);
        $this->assertSame($row->caption,$requests[2][0]['message']);
        Http::assertSentCount(3);
    }

    public function test_single_photo_also_keeps_its_own_description_and_general_post_message()
    {
        FacebookPublicationSetting::find(1)->update(['post_template'=>'✨ Encuentra tu favorita. {catalogo}']);
        $this->product(); $row=$this->preview(); $this->fakeMulti();
        $result=app(FacebookPublisher::class)->publishPreview($row->id,1,false);
        $this->assertSame('published',$result->status);
        $this->assertSame('90001',$result->items->first()->facebook_photo_id);
        $this->assertStringNotContainsString('Anillo',$result->caption);
        $this->assertStringContainsString('Anillo',$result->items->first()->caption);
        Http::assertSentCount(2);
    }

    public function test_changing_general_template_invalidates_approved_preview()
    {
        FacebookPublicationSetting::find(1)->update(['post_template'=>'✨ Joyas para ti.']);
        $this->product(); $row=$this->preview(); $this->fakeMulti();
        FacebookPublicationSetting::find(1)->update(['post_template'=>'💛 Descubre nuestra selección.']);
        $this->assertSame('skipped',app(FacebookPublisher::class)->publishPreview($row->id,1,false)->status);
        Http::assertNothingSent();
    }

    public function test_general_template_accepts_only_general_fields()
    {
        $data=$this->payload(); $data['post_template']='✨ Conoce {tienda}: {catalogo}';
        $this->post(route('facebook.save'),$data)->assertRedirect();
        $this->assertSame($data['post_template'],FacebookPublicationSetting::find(1)->post_template);
        $data['post_template']='{descripcion} {precio}';
        $this->postJson(route('facebook.save'),$data)->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_multiple_category_selection_includes_union_and_all_removes_filter()
    {
        DB::table('categorias')->insert([['id'=>2,'cNombreCategoria'=>'CADENAS'],['id'=>3,'cNombreCategoria'=>'PULSERAS']]);
        $one=$this->product(['id_categoria'=>1]); $two=$this->product(['id_categoria'=>2]); $three=$this->product(['id_categoria'=>3]);
        $slot=FacebookPublicationSlot::find(2); $slot->update(['category_ids'=>[1,2],'product_count'=>10]);
        $row=app(FacebookPublisher::class)->preview($slot->fresh(),1);
        $this->assertEqualsCanonicalizing([$one->id,$two->id],$row->items->pluck('product_id')->all());
        $slot->update(['category_ids'=>[]]);
        $row=app(FacebookPublisher::class)->preview($slot->fresh(),1);
        $this->assertEqualsCanonicalizing([$one->id,$two->id,$three->id],$row->items->pluck('product_id')->all());
        Http::assertNothingSent();
    }

    public function test_categories_can_be_combined_with_newest_and_unseen_rules()
    {
        DB::table('categorias')->insert(['id'=>2,'cNombreCategoria'=>'CADENAS']);
        $selected=$this->product(['id_categoria'=>1]); $this->product(['id_categoria'=>2]);
        foreach (['newest','unseen'] as $rule) {
            $slot=FacebookPublicationSlot::find(1); $slot->update(['rule'=>$rule,'category_ids'=>[1]]);
            $this->assertEquals($selected->id,app(FacebookPublisher::class)->preview($slot->fresh(),1)->product_id);
        }
        Http::assertNothingSent();
    }

    public function test_save_all_or_multiple_categories_and_validate_custom_selection()
    {
        DB::table('categorias')->insert(['id'=>2,'cNombreCategoria'=>'CADENAS']);
        $data=$this->payload(); $data['slots'][1]['category_mode']='selected'; $data['slots'][1]['category_ids']=[1,2,1];
        $this->post(route('facebook.save'),$data)->assertRedirect();
        $this->assertSame([1,2],FacebookPublicationSlot::find(1)->categoryIds());
        $data['slots'][1]['category_mode']='all';
        $this->post(route('facebook.save'),$data)->assertRedirect();
        $this->assertSame([],FacebookPublicationSlot::find(1)->categoryIds());
        $this->assertNull(FacebookPublicationSlot::find(1)->category_id);
        $data['slots'][1]['category_mode']='selected'; $data['slots'][1]['category_ids']=[];
        $this->postJson(route('facebook.save'),$data)->assertStatus(422);
        $data['slots'][1]['category_ids']=[9999];
        $this->postJson(route('facebook.save'),$data)->assertStatus(422);
        $this->get(route('facebook.index'))->assertOk()->assertSee('Todas las categorías')->assertSee('Elegir una o varias');
        Http::assertNothingSent();
    }

    public function test_changing_category_filter_rechecks_all_approved_products()
    {
        DB::table('categorias')->insert(['id'=>2,'cNombreCategoria'=>'CADENAS']);
        $this->product(['id_categoria'=>1]); $this->product(['id_categoria'=>2]);
        $row=$this->multiPreview(2); $this->fakeMulti();
        FacebookPublicationSlot::find(1)->update(['category_ids'=>[1]]);
        $this->assertSame('skipped',app(FacebookPublisher::class)->publishPreview($row->id,1,false)->status);
        Http::assertNothingSent();
    }

    public function test_varied_selection_takes_different_categories_before_repeating()
    {
        DB::table('categorias')->insert([['id'=>2,'cNombreCategoria'=>'CADENAS'],['id'=>3,'cNombreCategoria'=>'PULSERAS']]);
        $this->product(['id_categoria'=>3]); $this->product(['id_categoria'=>2]);
        for ($index=0;$index<4;$index++) $this->product(['id_categoria'=>1]);
        $slot=FacebookPublicationSlot::find(1); $slot->update(['rule'=>'varied','product_count'=>3]);
        $row=$this->preview();
        $categories=Producto::whereIn('id',$row->items->pluck('product_id'))->pluck('id_categoria')->unique()->all();
        $this->assertCount(3,$categories);
        $this->assertCount(3,$row->items); Http::assertNothingSent();
    }

    public function test_automatic_rules_rotate_previous_day_and_expensive_orders_by_price()
    {
        $a=$this->product(['precio_venta'=>900]);
        $b=$this->product(['precio_venta'=>600]);
        $c=$this->product(['precio_venta'=>300]);
        $slot=FacebookPublicationSlot::find(1);
        $slot->update(['rule'=>'expensive','product_count'=>2]);
        $first=$this->preview();
        $this->assertEquals([$a->id,$b->id],$first->items->pluck('product_id')->all());
        $first->update(['status'=>'published','published_at'=>now()->subDay()]);
        foreach (['newest','category','unseen','varied','mixed','expensive'] as $rule) {
            $slot->update(['rule'=>$rule,'product_count'=>1]);
            $this->assertEquals($c->id,$this->preview()->product_id,$rule);
        }
        $slot->update(['rule'=>'expensive','product_count'=>3]);
        $this->assertCount(3,$this->preview()->items);
        Http::assertNothingSent();
    }

    public function test_varied_selection_can_fill_from_one_category_and_honors_cooldown()
    {
        DB::table('categorias')->insert(['id'=>2,'cNombreCategoria'=>'CADENAS']);
        for ($index=0;$index<3;$index++) $this->product(['id_categoria'=>1]);
        $recent=$this->product(['id_categoria'=>2]); $this->firstPublished($recent);
        FacebookPublicationSlot::find(1)->update(['rule'=>'varied','product_count'=>3]);
        $row=$this->preview();
        $this->assertCount(3,$row->items);
        $this->assertNotContains($recent->id,$row->items->pluck('product_id')->all());
        Http::assertNothingSent();
    }

    public function test_manual_selection_uses_exact_products_in_the_chosen_order()
    {
        $one=$this->product(); $two=$this->product(); $this->product();
        FacebookPublicationSlot::find(1)->update(['rule'=>'manual','product_ids'=>[$one->id,$two->id],'product_count'=>2]);
        $row=$this->preview();
        $this->assertSame([$one->id,$two->id],array_map('intval',$row->items->pluck('product_id')->all()));
        $this->fakeMulti();
        $this->assertSame('published',app(FacebookPublisher::class)->publishPreview($row->id,1,false)->status);
        Http::assertSentCount(3);
    }

    public function test_unavailable_manual_piece_omits_entire_group_without_replacement()
    {
        $one=$this->product(); $two=$this->product(); $this->product();
        FacebookPublicationSlot::find(1)->update(['rule'=>'manual','product_ids'=>[$one->id,$two->id]]);
        $two->update(['existencia'=>0]);
        $this->assertSame('skipped',$this->preview()->status);
        Http::assertNothingSent();
    }

    public function test_manual_selection_change_invalidates_an_approved_preview()
    {
        $one=$this->product(); $two=$this->product();
        FacebookPublicationSlot::find(1)->update(['rule'=>'manual','product_ids'=>[$one->id,$two->id]]);
        $row=$this->preview(); $this->fakeMulti();
        FacebookPublicationSlot::find(1)->update(['product_ids'=>[$two->id,$one->id]]);
        $this->assertSame('skipped',app(FacebookPublisher::class)->publishPreview($row->id,1,false)->status);
        Http::assertNothingSent();
    }

    public function test_manual_configuration_validates_pieces_and_sets_count()
    {
        $one=$this->product(); $two=$this->product();
        $data=$this->payload(); $data['slots'][1]['rule']='manual'; $data['slots'][1]['product_ids']=[$one->id,$two->id];
        $this->post(route('facebook.save'),$data)->assertRedirect();
        $this->assertSame([$one->id,$two->id],FacebookPublicationSlot::find(1)->productIds());
        $this->assertEquals(2,FacebookPublicationSlot::find(1)->product_count);
        $data['slots'][1]['product_ids']=[];
        $this->postJson(route('facebook.save'),$data)->assertStatus(422);
        $data['slots'][1]['product_ids']=[$one->id,$one->id];
        $this->postJson(route('facebook.save'),$data)->assertStatus(422);
        $one->update(['existencia'=>0]); $data['slots'][1]['product_ids']=[$one->id];
        $this->postJson(route('facebook.save'),$data)->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_product_picker_searches_name_and_code_and_excludes_ineligible_products()
    {
        $one=$this->product(['descripcion'=>'Anillo especial','codigo_barras'=>'PICK-001']);
        $this->product(['descripcion'=>'Anillo sin stock','existencia'=>0]);
        $this->product(['descripcion'=>'Anillo sin imagen','img'=>'not-found.png']);
        $this->getJson(route('facebook.products',['q'=>'Anillo']))->assertOk()->assertJsonCount(1,'products')->assertJsonPath('products.0.id',$one->id);
        $this->getJson(route('facebook.products',['q'=>'PICK-001']))->assertOk()->assertJsonCount(1,'products');
        $this->getJson(route('facebook.products',['q'=>'a']))->assertStatus(422);
        $this->get(route('facebook.index'))->assertOk()->assertSee('Selección variada')->assertSee('Selección manual');
        $user=User::create(['name'=>'Sin permiso','email'=>'picker@test.local','password'=>'test']);
        $this->actingAs($user)->getJson(route('facebook.products',['q'=>'Anillo']))->assertStatus(403);
        Http::assertNothingSent();
    }

    public function test_same_manual_product_can_be_configured_in_different_slots()
    {
        $product=$this->product(); $data=$this->payload();
        foreach ([1,2] as $id) {
            $data['slots'][$id]['rule']='manual'; $data['slots'][$id]['product_ids']=[$product->id];
        }
        $this->post(route('facebook.save'),$data)->assertRedirect();
        foreach ([1,2] as $id) $this->assertSame([$product->id],FacebookPublicationSlot::find($id)->productIds());
        Http::assertNothingSent();
    }

    private function messageTemplatePayload(): array
    {
        return ['name'=>'Navidad personalizada','occasion'=>'Navidad','post_template'=>'🎄 Un detalle para regalar con cariño. {tienda} {catalogo}',
            'template'=>'✨ {descripcion}\n{precio}\nCódigo: {codigo}\n{enlace}'];
    }

    public function test_template_library_includes_occasions_without_changing_current_messages()
    {
        $this->assertSame(5,\App\FacebookMessageTemplate::count());
        foreach (['Navidad','San Valentín','Día de las Madres','Cumpleaños y aniversarios'] as $occasion) {
            $this->assertTrue(\App\FacebookMessageTemplate::where('occasion',$occasion)->exists());
        }
        $this->assertNull(FacebookPublicationSetting::find(1)->post_template);
        $this->get(route('facebook.templates.index'))->assertOk()->assertSee('Navidad')->assertSee('Nueva plantilla');
        $this->get(route('facebook.templates.create'))->assertOk()->assertSee('Texto principal de la publicación');
        $this->get(route('facebook.index'))->assertOk()->assertSee('Cargar en los textos')->assertSee('Administrar plantillas');
        Http::assertNothingSent();
    }

    public function test_template_create_edit_and_delete_keep_loaded_configuration_unchanged()
    {
        $settings=FacebookPublicationSetting::find(1)->toArray();
        $data=$this->messageTemplatePayload();
        $this->post(route('facebook.templates.store'),$data)->assertRedirect(route('facebook.templates.index'));
        $template=\App\FacebookMessageTemplate::where('name',$data['name'])->firstOrFail();
        $this->get(route('facebook.templates.edit',$template->id))->assertOk()->assertSee('Navidad personalizada');
        $data['name']='Mi Navidad'; $data['post_template']='🎁 Celebremos en {tienda}';
        $this->put(route('facebook.templates.update',$template->id),$data)->assertRedirect();
        $this->assertSame('Mi Navidad',$template->fresh()->name);
        $this->delete(route('facebook.templates.destroy',$template->id))->assertRedirect();
        $this->assertNull($template->fresh());
        $this->assertSame($settings,FacebookPublicationSetting::find(1)->toArray());
        Http::assertNothingSent();
    }

    public function test_saved_template_can_be_loaded_and_saved_then_previewed_without_sending()
    {
        $template=\App\FacebookMessageTemplate::where('occasion','Navidad')->firstOrFail();
        $this->getJson(route('facebook.templates.show',$template->id))->assertOk()->assertJsonPath('post_template',$template->post_template)->assertDontSee('test-secret-do-not-persist');
        $this->assertNull(FacebookPublicationSetting::find(1)->post_template);
        $data=$this->payload(); $data['post_template']=$template->post_template; $data['template']=$template->template; $data['show_price']=0;
        $this->post(route('facebook.save'),$data)->assertRedirect();
        $this->product(); $row=$this->preview();
        $this->assertStringContainsString('Esta Navidad',$row->caption);
        $this->assertStringContainsString('Anillo de plata',$row->items->first()->caption);
        $this->assertStringNotContainsString('250',$row->items->first()->caption);
        $loaded=FacebookPublicationSetting::find(1)->post_template;
        $this->delete(route('facebook.templates.destroy',$template->id))->assertRedirect();
        $this->assertSame($loaded,FacebookPublicationSetting::find(1)->post_template);
        $this->assertFalse(FacebookPublicationSetting::find(1)->enabled);
        Http::assertNothingSent();
    }

    public function test_template_library_validates_fields_and_required_description()
    {
        $data=$this->messageTemplatePayload(); $data['post_template']='{precio}';
        $this->postJson(route('facebook.templates.store'),$data)->assertStatus(422)->assertJsonValidationErrors('post_template');
        $data=$this->messageTemplatePayload(); $data['template']='Texto sin descripción';
        $this->postJson(route('facebook.templates.store'),$data)->assertStatus(422)->assertJsonValidationErrors('template');
        $data=$this->messageTemplatePayload(); $data['name']='';
        $this->postJson(route('facebook.templates.store'),$data)->assertStatus(422);
        $data=$this->messageTemplatePayload(); $data['post_template']=str_repeat('a',2001);
        $this->postJson(route('facebook.templates.store'),$data)->assertStatus(422);
        $this->assertSame(5,\App\FacebookMessageTemplate::count());
        Http::assertNothingSent();
    }

    public function test_template_library_requires_manage_facebook_permission_for_every_action()
    {
        $template=\App\FacebookMessageTemplate::first();
        $user=User::create(['name'=>'Sin permiso','email'=>'templates@test.local','password'=>'test']);
        $this->actingAs($user);
        foreach ([route('facebook.templates.index'),route('facebook.templates.create'),route('facebook.templates.edit',$template->id),route('facebook.templates.show',$template->id)] as $url) $this->getJson($url)->assertStatus(403);
        $this->postJson(route('facebook.templates.store'),$this->messageTemplatePayload())->assertStatus(403);
        $this->putJson(route('facebook.templates.update',$template->id),$this->messageTemplatePayload())->assertStatus(403);
        $this->deleteJson(route('facebook.templates.destroy',$template->id))->assertStatus(403);
        $this->assertSame(5,\App\FacebookMessageTemplate::count()); Http::assertNothingSent();
    }

    public function test_material_filters_work_with_every_automatic_selection_rule()
    {
        DB::table('materiales')->insert(['id'=>2,'cNombreMaterial'=>'ACERO']);
        $selected=$this->product(['id_material'=>2]); $this->product(['id_material'=>1]);
        foreach (['newest','category','unseen','varied'] as $rule) {
            $slot=FacebookPublicationSlot::find(1); $slot->update(['rule'=>$rule,'material_ids'=>[2],'product_count'=>10]);
            $row=$this->preview();
            $this->assertSame([$selected->id],array_map('intval',$row->items->pluck('product_id')->all()));
        }
        Http::assertNothingSent();
    }

    public function test_multiple_materials_and_categories_are_combined_as_intersection()
    {
        DB::table('materiales')->insert([['id'=>2,'cNombreMaterial'=>'ACERO'],['id'=>3,'cNombreMaterial'=>'ORO']]);
        DB::table('categorias')->insert(['id'=>2,'cNombreCategoria'=>'CADENA']);
        $one=$this->product(['id_categoria'=>1,'id_material'=>1]);
        $two=$this->product(['id_categoria'=>1,'id_material'=>2]);
        $this->product(['id_categoria'=>2,'id_material'=>2]); $this->product(['id_categoria'=>1,'id_material'=>3]);
        FacebookPublicationSlot::find(1)->update(['category_ids'=>[1],'material_ids'=>[1,2],'product_count'=>10]);
        $row=$this->preview();
        $this->assertEqualsCanonicalizing([$one->id,$two->id],$row->items->pluck('product_id')->all());
        FacebookPublicationSlot::find(1)->update(['category_ids'=>[],'material_ids'=>[]]);
        $this->assertCount(4,$this->preview()->items); Http::assertNothingSent();
    }

    public function test_material_settings_can_select_several_clear_all_or_reject_invalid_selection()
    {
        DB::table('materiales')->insert(['id'=>2,'cNombreMaterial'=>'ACERO']);
        $data=$this->payload(); $data['slots'][1]['material_mode']='selected'; $data['slots'][1]['material_ids']=[1,2,1];
        $this->post(route('facebook.save'),$data)->assertRedirect();
        $this->assertSame([1,2],FacebookPublicationSlot::find(1)->materialIds());
        $data['slots'][1]['material_mode']='all';
        $this->post(route('facebook.save'),$data)->assertRedirect();
        $this->assertSame([],FacebookPublicationSlot::find(1)->materialIds());
        $data['slots'][1]['material_mode']='selected'; $data['slots'][1]['material_ids']=[];
        $this->postJson(route('facebook.save'),$data)->assertStatus(422);
        $data['slots'][1]['material_ids']=[99999];
        $this->postJson(route('facebook.save'),$data)->assertStatus(422);
        $this->get(route('facebook.index'))->assertOk()->assertSee('Todos los materiales')->assertSee('Materiales incluidos');
        Http::assertNothingSent();
    }

    public function test_manual_search_and_saving_respect_selected_materials()
    {
        DB::table('materiales')->insert(['id'=>2,'cNombreMaterial'=>'ACERO']);
        $valid=$this->product(['id_material'=>2]); $other=$this->product(['id_material'=>1]);
        $this->getJson(route('facebook.products',['q'=>'Anillo','material_ids'=>[2]]))->assertOk()->assertJsonCount(1,'products')->assertJsonPath('products.0.id',$valid->id);
        $data=$this->payload(); $data['slots'][1]=array_merge($data['slots'][1],['rule'=>'manual','material_mode'=>'selected','material_ids'=>[2],'product_ids'=>[$other->id]]);
        $this->postJson(route('facebook.save'),$data)->assertStatus(422);
        $data['slots'][1]['product_ids']=[$valid->id];
        $this->post(route('facebook.save'),$data)->assertRedirect();
        $this->assertSame([$valid->id],$this->preview()->items->pluck('product_id')->map(function($id){return (int)$id;})->all());
        Http::assertNothingSent();
    }

    public function test_material_filter_is_rechecked_before_publishing()
    {
        DB::table('materiales')->insert(['id'=>2,'cNombreMaterial'=>'ACERO']);
        $this->product(['id_material'=>1]); $row=$this->preview(); $this->fakeMulti();
        FacebookPublicationSlot::find(1)->update(['material_ids'=>[2]]);
        $this->assertSame('skipped',app(FacebookPublisher::class)->publishPreview($row->id,1,false)->status);
        Http::assertNothingSent();
    }

    public function test_newest_returns_ten_latest_eligible_products_of_selected_category_without_day_cutoff()
    {
        DB::table('categorias')->insert(['id'=>2,'cNombreCategoria'=>'OTRA']);
        $eligible=[];
        for ($index=0;$index<12;$index++) $eligible[]=$this->product(['descripcion'=>'Pieza '.$index,'created_at'=>now()->subDays(90-$index)]);
        $latest=end($eligible); $this->firstPublished($latest);
        $this->product(['id_categoria'=>2]);
        $this->product(['existencia'=>0]);
        $this->product(['lActivo'=>0]);
        $this->product(['img'=>'missing.png']);
        FacebookPublicationSlot::find(1)->update(['rule'=>'newest','category_ids'=>[1],'product_count'=>10]);
        $row=$this->preview();
        $expected=array_map(function($product){return $product->id;},array_slice(array_reverse($eligible),0,10));
        $this->assertSame($expected,array_map('intval',$row->items->pluck('product_id')->all()));
        $this->assertCount(10,$row->items);
        Http::assertNothingSent();
    }

    public function test_twenty_products_can_be_selected_manually_and_automatically_and_sent_together()
    {
        $ids=[];
        for($index=0;$index<20;$index++) $ids[]=$this->product(['descripcion'=>'Pieza '.$index])->id;
        $data=$this->payload(); $data['post_template']='✨ Descubre {cantidad} piezas en {tienda}.';
        $data['slots'][1]=array_merge($data['slots'][1],['rule'=>'manual','product_ids'=>$ids,'product_count'=>20]);
        $data['slots'][2]=array_merge($data['slots'][2],['rule'=>'newest','product_count'=>20]);
        $this->post(route('facebook.save'),$data)->assertRedirect();
        $this->assertCount(20,FacebookPublicationSlot::find(1)->productIds());
        $automatic=app(FacebookPublisher::class)->preview(FacebookPublicationSlot::find(2),1);
        $this->assertCount(20,$automatic->items);
        $row=$this->preview(); $this->fakeMulti();
        $published=app(FacebookPublisher::class)->publishPreview($row->id,1,false);
        $this->assertSame('published',$published->status);
        $this->assertSame(20,$published->items()->whereNotNull('facebook_photo_id')->count());
        Http::assertSentCount(21);
        $feed=Http::recorded(function($request){return strpos($request->url(),'/feed')!==false;})->first()[0];
        $this->assertCount(20,json_decode($feed['attached_media'],true));
        $this->assertSame(13,$published->reviewWaitMinutes());
        $data['slots'][1]['product_ids'][]=$this->product()->id;
        $this->postJson(route('facebook.save'),$data)->assertStatus(422);
    }

    private function automaticReel(): array
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 15:50:00','UTC'));
        for($i=0;$i<3;$i++) $p=$this->product(['descripcion'=>'Pieza reel '.$i]);
        $this->firstPublished($p); config(['facebook_publications.allow_live'=>true]);
        FacebookPublicationSetting::find(1)->update(['enabled'=>true]);
        $slot=FacebookPublicationSlot::find(1);$slot->update(['rule'=>'newest']);
        $plan=app(\App\Services\FacebookEditorialCalendar::class)->create($slot,Carbon::parse('2026-12-01','America/Mexico_City'));
        $this->post(route('facebook.calendar.videos',$plan->id),['automatic_videos'=>1,'video_count'=>3])->assertSessionHasNoErrors();
        $plan->update(['enabled'=>true]);
        $scheduler=app(\App\Services\FacebookReelScheduler::class);
        $this->assertSame(1,$scheduler->prepare()); $this->assertSame(0,$scheduler->prepare());
        $v=\App\FacebookVideo::firstOrFail();mkdir($v->directoryPath(),0777,true);
        file_put_contents($v->directoryPath().'/video.mp4','simulated-mp4');
        $v->update(['status'=>'ready','file_hash'=>hash_file('sha256',$v->directoryPath().'/video.mp4')]);
        return [$scheduler,$v,$plan];
    }

    public function test_automatic_reel_waits_for_time_uploads_once_and_confirms_publication_by_get()
    {
        list($scheduler,$video,$plan)=$this->automaticReel();
        $this->assertSame(0,$scheduler->dispatch());Http::assertNothingSent();
        $this->get(route('facebook.calendar'))->assertOk()->assertSee('Reel automático');
        Carbon::setTestNow(Carbon::parse('2026-12-01 16:00:00','UTC'));
        $this->assertSame(0,app(FacebookPublisher::class)->dispatch());
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function($r) {
            if(strpos($r->url(),'rupload.facebook.com')!==false) return Http::response(['success'=>true]);
            if($r->method()==='GET') return Http::response(['status'=>['video_status'=>'ready','publishing_phase'=>['status'=>'completed','publish_status'=>'published']]]);
            return Http::response(($r['upload_phase'] ?? '')==='start'?['video_id'=>'888999','upload_url'=>'https://untrusted.invalid/']:['success'=>true]);
        });
        $this->assertSame(1,$scheduler->dispatch()); $this->assertSame(0,$scheduler->dispatch());
        $row=$video->publication->fresh();$this->assertSame('uncertain',$row->status);$this->assertSame('888999',$row->facebook_id);
        Http::assertSentCount(3);
        Http::assertSent(function($r) {return $r->url()==='https://rupload.facebook.com/video-upload/v27.0/888999' && $r->hasHeader('Authorization','OAuth test-secret-do-not-persist') && $r->hasHeader('file_size','13');});
        $scheduler->reconcile();$this->assertSame('published',$row->fresh()->status); Http::assertSentCount(4);
        $scheduler->reconcile();$this->assertSame(0,$scheduler->dispatch());Http::assertSentCount(4);
        $this->assertNotNull($plan->days()->whereDate('date','2026-12-01')->first()->completed_at);
        $this->assertStringNotContainsString('test-secret',$row->fresh()->toJson());
    }

    public function test_automatic_reel_uncertain_finish_is_never_retried_and_can_be_reviewed_by_reads()
    {
        list($scheduler,$video)=$this->automaticReel();
        Carbon::setTestNow(Carbon::parse('2026-12-01 16:00:00','UTC'));
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function($r) {
            if(strpos($r->url(),'rupload.facebook.com')!==false) return Http::response(['success'=>true]);
            if($r->method()==='GET') return Http::response(['status'=>['video_status'=>'ready','publishing_phase'=>['status'=>'not_started']]]);
            if(($r['upload_phase'] ?? '')==='finish') throw new \Illuminate\Http\Client\ConnectionException('Do not persist this secret');
            return Http::response(['video_id'=>'888999']);
        });
        $this->assertSame(1,$scheduler->dispatch()); $scheduler->reconcile();
        $this->assertSame('uncertain',$video->publication->fresh()->status);
        $this->assertSame(0,$scheduler->dispatch());
        Http::assertSent(function($r){return $r->method()==='GET';});
        $this->assertStringNotContainsString('secret',$video->publication->fresh()->reason);
    }

    public function test_automatic_reel_rechecks_stock_pauses_and_permissions_and_simulation_never_contacts_meta()
    {
        list($scheduler,$video,$plan)=$this->automaticReel();
        Carbon::setTestNow(Carbon::parse('2026-12-01 16:00:00','UTC'));
        Producto::whereKey($video->pieces[0]['id'])->update(['existencia'=>0]);
        $this->assertSame(0,$scheduler->dispatch());$this->assertSame('skipped',$video->publication->fresh()->status);
        $other=User::create(['name'=>'Sin permiso','email'=>'reel-no@test.local','password'=>'test']);
        $this->actingAs($other)->postJson(route('facebook.calendar.videos',$plan->id),['automatic_videos'=>1,'video_count'=>3])->assertStatus(403);
        $this->actingAs($this->admin);
        Carbon::setTestNow(Carbon::parse('2026-12-08 15:50:00','UTC'));
        Producto::whereKey($video->pieces[0]['id'])->update(['existencia'=>2]);
        $this->assertSame(1,$scheduler->prepare());
        $v=\App\FacebookVideo::latest('id')->first();mkdir($v->directoryPath(),0777,true);file_put_contents($v->directoryPath().'/video.mp4','simulated-mp4');
        $v->update(['status'=>'ready','file_hash'=>hash_file('sha256',$v->directoryPath().'/video.mp4')]);
        Carbon::setTestNow(Carbon::parse('2026-12-08 16:00:00','UTC'));
        $this->assertSame(1,$scheduler->dispatch(true));$this->assertSame('simulated',$v->publication->fresh()->status);
        $this->assertSame(0,$scheduler->dispatch(true));Http::assertNothingSent();
    }

    public function test_reel_reconciliation_accepts_complete_and_recovers_old_records_without_republishing()
    {
        $published=Carbon::parse('2026-11-30T18:25:02+0000');
        $row=FacebookPublication::create(['occurrence_key'=>'old-complete-reel','origin'=>'manual','destination'=>'reel','status'=>'uncertain',
            'page_id'=>'123456','facebook_id'=>'1087486337683384','reel_stage'=>'processing','attempted_at'=>now()->subDay()]);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function($r) {
            $this->assertSame('GET',$r->method());
            return Http::response(['status'=>['video_status'=>'ready','uploading_phase'=>['status'=>'complete'],'processing_phase'=>['status'=>'complete'],
                'publishing_phase'=>['status'=>'complete','publish_status'=>'published','publish_time'=>'2026-11-30T18:25:02+0000']]]);
        });
        $scheduler=app(\App\Services\FacebookReelScheduler::class);$scheduler->reconcile();
        $this->assertSame('published',$row->fresh()->status);
        $this->assertSame($published->timestamp,$row->fresh()->published_at->timestamp);
        $scheduler->reconcile();Http::assertSentCount(1);
    }

    public function test_replace_preview_keeps_other_pieces_honors_filters_and_applies_next_scheduled_selection()
    {
        $ids=[];for($i=0;$i<6;$i++) $ids[]=$this->product(['descripcion'=>'Cambio '.$i,'precio_venta'=>200+$i])->id;
        $this->product(['existencia'=>0]);$this->product(['id_categoria'=>2]);
        $slot=FacebookPublicationSlot::find(1);$slot->update(['rule'=>'newest','category_ids'=>[1],'material_ids'=>[1],'product_count'=>3]);
        $row=$this->preview();$before=array_map('intval',$row->items->pluck('product_id')->all());
        Carbon::setTestNow(now()->subMinute());
        $response=$this->post(route('facebook.preview.replace',$row->id),['product_ids'=>[$before[0],$before[2]],'apply_schedule'=>1])->assertRedirect();
        $new=FacebookPublication::where('origin','manual')->latest('id')->first();$after=array_map('intval',$new->items->pluck('product_id')->all());
        $this->assertCount(3,$after);$this->assertSame($before[1],$after[1]);$this->assertNotContains($after[0],$before);$this->assertNotContains($after[2],$before);
        $this->assertCount(1,DB::table('facebook_selection_overrides')->get());
        $this->get(route('facebook.preview.show',$new->id))->assertOk()->assertSee('Cambiar piezas seleccionadas');
        Carbon::setTestNow(now()->addMinute());
        $this->firstPublished(Producto::find($ids[0]));$this->live();FacebookPublicationSetting::find(1)->update(['enabled'=>true]);
        app(FacebookPublisher::class)->dispatch();
        $scheduled=FacebookPublication::where('origin','scheduled')->firstOrFail();
        $this->assertSame($after,array_map('intval',$scheduled->items->pluck('product_id')->all()));
        $this->assertSame('published',$scheduled->status);
    }

    public function test_video_caption_pairs_references_with_real_descriptions_and_keeps_whatsapp_contact()
    {
        \App\HomepageSetting::setValue('contact_phone','9994459061');
        $text=app(\App\Services\FacebookVideoText::class)->caption([
            ['code'=>'DR03','name'=>'BROQUEL DE ORO 10K NÚMERO 3'],['code'=>'BV200','name'=>'CADENA DE PLATA']]);
        $this->assertStringContainsString('DR03 — BROQUEL DE ORO 10K NÚMERO 3',$text);
        $this->assertStringContainsString('BV200 — CADENA DE PLATA',$text);
        $this->assertStringContainsString('https://wa.me/529994459061?text=JOYERIA',$text);
        $this->assertStringNotContainsString('Precio',$text);
        $this->assertStringContainsString(config('app.name'),$text);Http::assertNothingSent();
    }

    public function test_repeated_piece_replacement_never_reintroduces_previous_choices_and_preserves_selection_when_exhausted()
    {
        for($i=0;$i<5;$i++) $this->product(['descripcion'=>'Rotación '.$i]);
        FacebookPublicationSlot::find(1)->update(['rule'=>'newest','product_count'=>2]);
        $row=$this->preview();$first=array_map('intval',$row->items->pluck('product_id')->all());
        $this->post(route('facebook.preview.replace',$row->id),['product_ids'=>$first])->assertRedirect();
        $second=FacebookPublication::latest('id')->first();$secondIds=array_map('intval',$second->items->pluck('product_id')->all());
        $this->assertEmpty(array_intersect($first,$secondIds));
        $this->postJson(route('facebook.preview.replace',$second->id),['product_ids'=>$secondIds])->assertStatus(422);
        $this->assertTrue($second->fresh()->expires_at->isFuture());
        $this->post(route('facebook.preview.replace',$second->id),['product_ids'=>[$secondIds[0]]])->assertRedirect();
        $third=FacebookPublication::latest('id')->first();$thirdIds=array_map('intval',$third->items->pluck('product_id')->all());
        $this->assertSame($secondIds[1],$thirdIds[1]);$this->assertNotContains($thirdIds[0],array_merge($first,$secondIds));
        $this->postJson(route('facebook.preview.replace',$third->id),['product_ids'=>[$thirdIds[0]]])->assertStatus(422);
        $this->assertTrue($third->fresh()->expires_at->isFuture());Http::assertNothingSent();
    }

    public function test_video_replacement_history_is_shared_when_returning_to_an_older_version()
    {
        list($scheduler,$video)=$this->automaticReel();
        for($i=0;$i<3;$i++) $this->product(['descripcion'=>'Nueva '.$i]);
        $original=array_column($video->pieces,'id');
        $this->post(route('facebook.videos.replace',$video->id),['slot_id'=>1,'product_ids'=>[$original[1]]])->assertRedirect();
        $first=\App\FacebookVideo::latest('id')->first();$firstNew=$first->pieces[1]['id'];
        $this->post(route('facebook.videos.replace',$video->id),['slot_id'=>1,'product_ids'=>[$original[1]]])->assertRedirect();
        $second=\App\FacebookVideo::latest('id')->first();
        $this->assertNotEquals($firstNew,$second->pieces[1]['id']);$this->assertNotContains($second->pieces[1]['id'],$original);
        $this->assertSame($first->replacement_group,$second->replacement_group);$this->assertSame($video->fresh()->replacement_group,$second->replacement_group);
        Http::assertNothingSent();
    }

    public function test_replace_preview_with_insufficient_alternatives_preserves_original()
    {
        $p=$this->product();$row=$this->preview();
        $this->postJson(route('facebook.preview.replace',$row->id),['product_ids'=>[$p->id]])->assertStatus(422);
        $this->assertTrue($row->fresh()->expires_at->isFuture());$this->assertSame('draft',$row->fresh()->status);
        $u=User::create(['name'=>'Otro','email'=>'replacement@test.local','password'=>'test','role_id'=>Role::where('slug','admin')->value('id')]);
        $this->actingAs($u)->postJson(route('facebook.preview.replace',$row->id),['product_ids'=>[$p->id]])->assertStatus(403);
        Http::assertNothingSent();
    }

    public function test_replace_video_regenerates_pending_calendar_selection_without_touching_existing_mp4()
    {
        list($scheduler,$video)=$this->automaticReel();
        for($i=0;$i<3;$i++) $this->product(['descripcion'=>'Alternativa '.$i]);
        $before=array_column($video->pieces,'id');$hash=hash_file('sha256',$video->directoryPath().'/video.mp4');$publication=$video->publication;
        $this->post(route('facebook.videos.replace',$video->id),['slot_id'=>1,'product_ids'=>[$before[1]]])->assertRedirect();
        $new=\App\FacebookVideo::latest('id')->firstOrFail();$after=array_column($new->pieces,'id');
        $this->assertSame('pending',$new->status);$this->assertSame($before[0],$after[0]);$this->assertSame($before[2],$after[2]);$this->assertNotContains($after[1],$before);
        $this->assertEquals($publication->id,$new->publication_id);$this->assertNull($video->fresh()->publication_id);
        $this->assertSame($hash,hash_file('sha256',$video->directoryPath().'/video.mp4'));
        $this->assertSame('',$new->pieces[1]['price']);$this->assertSame('preparing',$publication->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_ready_omitted_video_can_publish_manually_despite_other_uncertain_records()
    {
        list($scheduler,$video)=$this->automaticReel();
        $original=$video->publication;$original->update(['status'=>'skipped','reason'=>'Omitido por una condición anterior']);
        FacebookPublication::create(['occurrence_key'=>'unrelated-uncertain','origin'=>'scheduled','status'=>'uncertain','product_id'=>$video->pieces[0]['id']]);
        $this->get(route('facebook.videos.show',$video->id))->assertOk()->assertSee('Publicar reel ahora');
        $this->post(route('facebook.videos.publish',$video->id),['caption'=>'Conoce nuestra selección.','confirmation'=>'PUBLICAR'])->assertRedirect();
        $manual=$video->fresh()->publication;$this->assertSame('manual',$manual->origin);$this->assertSame('preparing',$manual->status);
        $this->assertSame('skipped',$original->fresh()->status);
        $this->postJson(route('facebook.videos.publish',$video->id),['caption'=>'Otra copia','confirmation'=>'PUBLICAR'])->assertStatus(422);
        Http::assertNothingSent();
        // A manual send remains available while automatic generation is paused.
        FacebookPublicationSetting::find(1)->update(['enabled'=>false]);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function($r) {
            if($r->method()==='GET') return Http::response(['status'=>['publishing_phase'=>['status'=>'completed','publish_status'=>'published']]]);
            if(strpos($r->url(),'rupload.facebook.com')!==false) return Http::response(['success'=>true]);
            return Http::response(($r['upload_phase'] ?? '')==='start'?['video_id'=>'999888']:['success'=>true]);
        });
        $this->assertSame(1,$scheduler->dispatch());$scheduler->reconcile();
        $this->assertSame('published',$manual->fresh()->status);$this->assertSame(0,$scheduler->dispatch());Http::assertSentCount(4);
        $this->postJson(route('facebook.videos.publish',$video->id),['caption'=>'Otra copia','confirmation'=>'PUBLICAR'])->assertStatus(422);
        $this->assertSame('uncertain',FacebookPublication::where('occurrence_key','unrelated-uncertain')->first()->status);
    }

    public function test_manual_video_publish_checks_stock_owner_and_publish_permission()
    {
        list($scheduler,$video)=$this->automaticReel();
        $original=$video->publication;$original->update(['status'=>'skipped']);
        $u=User::create(['name'=>'Sin acceso','email'=>'manual-video-no@test.local','password'=>'test']);
        $this->actingAs($u)->postJson(route('facebook.videos.publish',$video->id),['caption'=>'Texto','confirmation'=>'PUBLICAR'])->assertStatus(403);
        $u->update(['role_id'=>Role::where('slug','admin')->first()->id]);
        $this->actingAs($u->fresh())->postJson(route('facebook.videos.publish',$video->id),['caption'=>'Texto','confirmation'=>'PUBLICAR'])->assertNotFound();
        $this->actingAs($this->admin);
        Producto::whereKey($video->pieces[0]['id'])->update(['existencia'=>0]);
        $this->postJson(route('facebook.videos.publish',$video->id),['caption'=>'Texto','confirmation'=>'PUBLICAR'])->assertStatus(422);
        $this->assertEquals($original->id,$video->fresh()->publication_id);
        Http::assertNothingSent();
    }

    public function test_video_creation_is_private_background_only_and_requires_available_pieces()
    {
        FacebookPublicationSetting::find(1)->update(['enabled'=>true]);
        $ids=[]; for($i=0;$i<3;$i++) $ids[]=$this->product(['descripcion'=>'Video '.$i])->id;
        $slot=FacebookPublicationSlot::first(); $slot->update(['rule'=>'manual','product_ids'=>$ids,'category_ids'=>[],'material_ids'=>[]]);
        $this->post(route('facebook.videos.store'),['slot_id'=>$slot->id,'count'=>3,'show_price'=>1])->assertRedirect();
        $v=\App\FacebookVideo::firstOrFail();
        $this->assertSame('pending',$v->status); $this->assertCount(3,$v->pieces); $this->assertSame('',$v->pieces[0]['price']);
        $this->get(route('facebook.videos.show',$v->id))->assertOk()->assertSee('Video en espera');
        $this->get(route('facebook.videos.file',$v->id))->assertNotFound();
        $this->postJson(route('facebook.videos.store'),['slot_id'=>$slot->id,'count'=>3,'show_price'=>0])->assertStatus(422);
        $v->update(['status'=>'failed']); Producto::whereKey($ids[0])->update(['existencia'=>0]);
        $this->postJson(route('facebook.videos.store'),['slot_id'=>$slot->id,'count'=>3,'show_price'=>0])->assertStatus(422);
        $other=User::create(['name'=>'Otro','email'=>'video@test.local','password'=>'test','role_id'=>$this->admin->role_id]);
        // An administrator also cannot download another user's private draft.
        $other->role_id=Role::where('slug','admin')->first()->id; $other->save();
        $this->actingAs($other)->get(route('facebook.videos.show',$v->id))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_video_renderer_rechecks_stock_and_command_does_not_repeat_completed_work()
    {
        FacebookPublicationSetting::find(1)->update(['enabled'=>true]);
        $p=$this->product(); $photo=app(FacebookCatalog::class)->photo($p);
        $v=\App\FacebookVideo::create(['user_id'=>$this->admin->id,'directory'=>(string)\Illuminate\Support\Str::uuid(),'brand'=>'Prueba',
            'pieces'=>[['id'=>$p->id,'photo'=>$photo['name'],'hash'=>$photo['hash']]],'status'=>'pending']);
        $renderer=app(\App\Services\FacebookVideoRenderer::class);
        $this->assertCount(1,$renderer->sources($v));
        Producto::whereKey($p->id)->update(['existencia'=>0]);
        try { $renderer->sources($v); $this->fail('Debe rechazar una pieza agotada'); } catch(\RuntimeException $e) { $this->assertStringContainsString('disponible',$e->getMessage()); }
        $mock=\Mockery::mock(\App\Services\FacebookVideoRenderer::class); $mock->shouldReceive('render')->once()->andReturnNull();
        $this->app->instance(\App\Services\FacebookVideoRenderer::class,$mock);
        $this->artisan('facebook:videos',['--id'=>$v->id])->assertExitCode(0);
        $this->assertSame('ready',$v->fresh()->status);
        $this->artisan('facebook:videos',['--id'=>$v->id])->assertExitCode(0);
        Http::assertNothingSent();
    }

    public function test_paused_automation_blocks_video_requests_and_keeps_pending_videos_without_rendering()
    {
        $v=\App\FacebookVideo::create(['user_id'=>$this->admin->id,'directory'=>(string)\Illuminate\Support\Str::uuid(),'brand'=>'Prueba','pieces'=>[],'status'=>'pending']);
        $mock=\Mockery::mock(\App\Services\FacebookVideoRenderer::class);$mock->shouldNotReceive('render');
        $this->app->instance(\App\Services\FacebookVideoRenderer::class,$mock);
        $this->artisan('facebook:videos',['--id'=>$v->id])->assertExitCode(0);
        $this->assertSame('pending',$v->fresh()->status);$this->assertNull($v->fresh()->started_at);
        $this->postJson(route('facebook.videos.store'),['slot_id'=>1,'count'=>3])->assertStatus(422)->assertJsonValidationErrors('video');
        $this->assertSame(0,app(\App\Services\FacebookReelScheduler::class)->prepare());
        try { (new \App\Services\FacebookVideoRenderer)->render($v);$this->fail('No debe renderizar con automatización pausada'); }
        catch(\App\Services\FacebookVideoPaused $e) {$this->assertFalse(is_dir($v->directoryPath()));}
        Http::assertNothingSent();
    }

    public function test_home_whatsapp_status_uses_selected_session_without_exposing_credentials()
    {
        config(['cache.default'=>'array','services.openwa.url'=>'http://openwa.test/api','services.openwa.system_key'=>'fake-dashboard-secret','services.openwa.source_system'=>'punto_de_venta']);
        $selected='11111111-1111-4111-8111-111111111111';$other='22222222-2222-4222-8222-222222222222';
        \App\HomepageSetting::setValue('wa_session_id',$selected);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['http://openwa.test/api/integrations/sessions'=>Http::response(['sourceSystem'=>'punto_de_venta','sessions'=>[
            ['id'=>$selected,'name'=>'punto-de-venta--principal','sourceSystem'=>'punto_de_venta','status'=>'disconnected','engineLoaded'=>false],
            ['id'=>$other,'name'=>'punto-de-venta--otra','sourceSystem'=>'punto_de_venta','status'=>'ready','engineLoaded'=>true],
        ]])]);
        $response=$this->getJson(route('home.whatsapp-status'))->assertOk()->assertJson(['state'=>'other','session'=>'principal','connected'=>1]);
        $this->assertStringNotContainsString('fake-dashboard-secret',$response->getContent());
        $this->assertStringNotContainsString($selected,$response->getContent());
        $this->getJson(route('home.whatsapp-status'))->assertOk();Http::assertSentCount(1);
        $u=User::create(['name'=>'Sin acceso','email'=>'home-channels@test.local','password'=>'test']);
        $this->actingAs($u)->getJson(route('home.whatsapp-status'))->assertStatus(403);
        $this->getJson(route('home.facebook-status'))->assertStatus(403);Http::assertSentCount(1);
    }

    public function test_home_facebook_summary_counts_only_confirmed_sends_today_without_contacting_meta()
    {
        foreach(['feed','story','reel'] as $i=>$format) FacebookPublication::create(['occurrence_key'=>'home-'.$i,'origin'=>'scheduled','status'=>'published',
            'destination'=>$format,'published_at'=>now(),'page_id'=>'123456']);
        FacebookPublication::create(['occurrence_key'=>'home-draft','origin'=>'manual','status'=>'draft','destination'=>'feed']);
        FacebookPublication::create(['occurrence_key'=>'home-old','origin'=>'scheduled','status'=>'published','destination'=>'feed','published_at'=>now()->subDays(2)]);
        $this->getJson(route('home.facebook-status'))->assertOk()->assertJson(['enabled'=>false,'active_slots'=>2,'today'=>['posts'=>1,'stories'=>1,'reels'=>1]])
            ->assertJsonMissing(['page_token'=>'test-secret-do-not-persist']);
        $html=view('home.channels')->render();$this->assertStringContainsString('data-home-channel="whatsapp"',$html);$this->assertStringContainsString('data-home-channel="facebook"',$html);
        Http::assertNothingSent();
    }

    public function test_history_paginates_on_server_and_returns_only_history_for_ajax()
    {
        for ($index=1;$index<=25;$index++) FacebookPublication::create([
            'occurrence_key'=>'history-'.$index,'origin'=>'manual','status'=>'skipped','reason'=>'Prueba de historial',
        ]);
        FacebookPublication::create(['occurrence_key'=>'unused-preview','origin'=>'manual','status'=>'draft']);
        $this->get(route('facebook.history',['history_page'=>2,'history_per_page'=>10]),['X-Requested-With'=>'XMLHttpRequest'])
            ->assertOk()->assertDontSee('fb-settings-form')->assertViewHas('history',function($history){
                return $history->total()===25 && $history->perPage()===10 && $history->currentPage()===2
                    && $history->getCollection()->pluck('id')->all()===range(15,6);
            });
        $this->get(route('facebook.history',['history_page'=>2,'history_per_page'=>10]))->assertRedirect(route('facebook.index').'?history_page=2&history_per_page=10#fb-history');
        $this->getJson(route('facebook.history',['history_per_page'=>10000]))->assertStatus(422);
        $user=User::create(['name'=>'Sin permiso','email'=>'history@test.local','password'=>'test']);
        $this->actingAs($user)->getJson(route('facebook.history'))->assertStatus(403);
        Http::assertNothingSent();
    }
}
