<?php
namespace Tests\Feature;

use App\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema,View};
use Tests\TestCase;

class CatalogoPdfTest extends TestCase
{
    public function test_download_requires_login_and_contains_only_available_public_products()
    {
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        Schema::create('productos',function(Blueprint $t) {
            $t->id();$t->string('codigo_barras');$t->string('descripcion');$t->decimal('precio_venta',9,2);
            $t->integer('existencia');$t->boolean('lActivo');$t->integer('id_categoria');$t->integer('id_material');$t->string('img')->nullable();$t->timestamp('created_at')->nullable();
        });
        Schema::create('materiales',function(Blueprint $t) {$t->id();$t->string('cNombreMaterial');$t->boolean('lActivo')->default(true);});
        Schema::create('categorias',function(Blueprint $t) {$t->id();$t->string('cNombreCategoria');$t->boolean('lActivo')->default(true);});
        Schema::create('producto_imagenes',function(Blueprint $t) {$t->id();$t->unsignedBigInteger('producto_id');$t->string('archivo');});
        DB::table('materiales')->insert([['id'=>1,'cNombreMaterial'=>'PLATA'],['id'=>2,'cNombreMaterial'=>'ORO']]);
        DB::table('categorias')->insert([['id'=>1,'cNombreCategoria'=>'ANILLO'],['id'=>2,'cNombreCategoria'=>'PULSERA']]);
        foreach([[1,1,2,1],[2,1,0,1],[3,0,3,1],[4,1,1,2]] as $data) DB::table('productos')->insert([
            'id'=>$data[0],'codigo_barras'=>'COD'.$data[0],'descripcion'=>'Pieza '.$data[0],'precio_venta'=>350,
            'lActivo'=>$data[1],'existencia'=>$data[2],'id_material'=>$data[3],'id_categoria'=>1]);
        foreach([5=>4.99,6=>5] as $id=>$price) DB::table('productos')->insert(['id'=>$id,'codigo_barras'=>'COD'.$id,
            'descripcion'=>'Pieza '.$id,'precio_venta'=>$price,'lActivo'=>1,'existencia'=>1,'id_material'=>1,'id_categoria'=>2]);
        DB::table('productos')->insert(['id'=>7,'codigo_barras'=>'COD7','descripcion'=>'Pulsera de oro','precio_venta'=>900,'lActivo'=>1,'existencia'=>1,'id_material'=>2,'id_categoria'=>2]);
        DB::table('productos')->where('id',5)->update(['created_at'=>'2026-12-07 10:00:00','descripcion'=>'Z pieza nueva']);
        DB::table('productos')->where('id',6)->update(['created_at'=>'2026-12-01 10:00:00','descripcion'=>'A pieza anterior']);
        $this->get(route('catalogo.descargar'))->assertRedirect(route('login'));
        $user=new User;$user->forceFill(['id'=>1,'name'=>'Prueba','email'=>'pdf@test.local']);$this->actingAs($user);
        $this->withoutExceptionHandling();
        $items=null;$sections=null;View::composer('catalogo.pdf',function($view) use (&$items,&$sections) {$items=$view->getData()['items'];$sections=$view->getData()['sections'];});
        $response=$this->get(route('catalogo.descargar'));
        $response->assertOk()->assertHeader('content-type','application/pdf');
        $this->assertStringContainsString('attachment;',$response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-',$response->getContent());
        $this->assertSame(['COD4','COD1','COD7','COD5','COD6'],$items->pluck('codigo')->all());
        $this->assertSame([2,3,4,5],$sections->pluck('start_page')->all());
        $this->assertSame('Consultar precio',$items->first()['precio']);
        $this->assertSame('$350.00 MXN',$items[1]['precio']);
        $this->assertSame('Consultar precio',$items[3]['precio']);
        $this->assertSame('$5.00 MXN',$items[4]['precio']);
        $this->get(route('catalogo.descargar',['mostrar_precios'=>0]))->assertOk();
        $this->assertSame([null,null,null,null,null],$items->pluck('precio')->all());
        $this->get(route('catalogo.opciones-pdf'))->assertOk()->assertJsonCount(2,'categorias')->assertJsonCount(2,'materiales');
        $this->get(route('catalogo.descargar',['categorias_modo'=>'elegidas','categorias'=>[2],'materiales_modo'=>'elegidos','materiales'=>[1]]))->assertOk();
        $this->assertSame(['COD5','COD6'],$items->pluck('codigo')->all());
        $this->assertSame([2],$sections->pluck('start_page')->all());
        $this->get(route('catalogo.descargar',['categorias'=>[1,2],'materiales'=>[1]]))->assertOk();
        $this->assertSame(['COD1','COD5','COD6'],$items->pluck('codigo')->all());
        $this->withExceptionHandling();
        $this->get(route('catalogo.descargar',['categorias_modo'=>'elegidas']))->assertSessionHasErrors('categorias');
    }
}
