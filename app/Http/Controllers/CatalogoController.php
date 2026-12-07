<?php

namespace App\Http\Controllers;
use App\Categorias;
use App\Materiales;
use App\Producto;
use App\HomepageSetting;
use Illuminate\Http\Request;
use App\Services\CatalogoPdfService;

class CatalogoController extends Controller
{
    private function visibleProducts()
    {
        return Producto::leftJoin('materiales', 'productos.id_material', '=', 'materiales.id')
            ->with('imagenesAdicionales')->leftJoin('categorias', 'productos.id_categoria', '=', 'categorias.id')
            ->where('productos.lActivo', 1)->where('productos.existencia', '>', 0)
            ->select('productos.*', 'materiales.cNombreMaterial', 'categorias.cNombreCategoria')->orderBy('productos.id', 'desc');
    }

    public function descargarPdf(Request $request, CatalogoPdfService $catalogo)
    {
        $data=$request->validate(['mostrar_precios'=>'sometimes|boolean',
            'categorias_modo'=>'sometimes|in:todas,elegidas','materiales_modo'=>'sometimes|in:todos,elegidos',
            'categorias'=>'nullable|array|max:200','categorias.*'=>'integer|exists:categorias,id',
            'materiales'=>'nullable|array|max:200','materiales.*'=>'integer|exists:materiales,id']);
        $query=$this->visibleProducts();
        foreach (['categorias'=>['categorias_modo','elegidas','productos.id_categoria'],'materiales'=>['materiales_modo','elegidos','productos.id_material']] as $key=>$filter) {
            $selected=($data[$filter[0]] ?? (!empty($data[$key]) ? $filter[1] : '')) === $filter[1];
            if (!$selected) continue;
            if (empty($data[$key])) throw \Illuminate\Validation\ValidationException::withMessages([$key=>'Selecciona al menos una opción o incluye todas.']);
            $query->whereIn($filter[2],array_unique($data[$key]));
        }
        $products=$query->reorder()->orderBy('categorias.cNombreCategoria')
            ->orderBy('materiales.cNombreMaterial')->orderBy('productos.created_at','desc')->orderBy('productos.id','desc')->get();
        return $catalogo->document($products,$request->boolean('mostrar_precios',true))
            ->download('Catalogo - '.\Illuminate\Support\Str::slug(config('app.name')).' - '.now()->format('Y-m-d').'.pdf');
    }

    public function opcionesPdf()
    {
        return response()->json([
            'categorias'=>Categorias::where('lActivo',1)->orderBy('cNombreCategoria')->get(['id','cNombreCategoria'])->map(function($row) { return ['id'=>$row->id,'nombre'=>$row->cNombreCategoria]; }),
            'materiales'=>Materiales::where('lActivo',1)->orderBy('cNombreMaterial')->get(['id','cNombreMaterial'])->map(function($row) { return ['id'=>$row->id,'nombre'=>$row->cNombreMaterial]; }),
        ])->header('Cache-Control','private, no-store');
    }

    public function index(){

        $telefonoWhatsapp = preg_replace('/\D/', '', (string) HomepageSetting::getValue('contact_phone', ''));
        if (strlen($telefonoWhatsapp) === 13 && strpos($telefonoWhatsapp, '521') === 0) {
            $telefonoWhatsapp = '52'.substr($telefonoWhatsapp, 3);
        } elseif (strlen($telefonoWhatsapp) === 10) {
            $telefonoWhatsapp = '52'.$telefonoWhatsapp;
        }
        if (!preg_match('/^[1-9][0-9]{7,14}$/D', $telefonoWhatsapp)) {
            $telefonoWhatsapp = '';
        }

        $lstProducto = array();
        $lstCategorias = Categorias::where('lActivo', 1)->get();
        $lstMateriales = Materiales::where('lActivo', 1)->get();
        $productos = $this->visibleProducts()->get();

        if(!is_null($productos)){
            foreach($productos as $producto){
                $lstProducto[] = array(
                    'id' => $producto->id,
                    'id_categoria' => $producto->id_categoria,
                    'id_material' => $producto->id_material,
                    'img' => $producto->img,
                    'imagenes_adicionales' => $producto->imagenesAdicionales->pluck('archivo')->all(),
                    'descripcion' => $producto->descripcion,
                    'precio_venta' => ($producto->cNombreMaterial == 'ORO' && $producto->cNombreCategoria != 'BROQUEL') ? '0.00' : $producto->precio_venta,
                    'cNombreMaterial' => $producto->cNombreMaterial,
                    'cNombreCategoria' => $producto->cNombreCategoria,
                    'codigo_barras' => $producto->codigo_barras,
                );
            }
        }
        // dd($lstProducto);
        $lstProducto = json_encode($lstProducto);
        $lstProducto = json_decode($lstProducto);
        return view("catalogo.catalogo_index", [
            'lstCategorias' => $lstCategorias,
            'lstMateriales' => $lstMateriales,
            'lstProducto' =>  $lstProducto,
            'telefonoWhatsapp' => $telefonoWhatsapp,
        ]);
        // return view("catalogo.catalogo_index");
    }

    public function verCategoria($id_categoria, $id_material){
        try{
            $lstProducto = Producto::where('id_categoria', $id_categoria)
            ->with('imagenesAdicionales')
            ->where('id_material', $id_material)
            ->where('lActivo', 1)
            ->where('existencia', '>', 0)
            ->orderBy('id', 'desc')
            ->select('productos.*')
            ->get();
            return response()->json([
                'lSuccess' => true,
                'lstProducto' => $lstProducto,
            ]);
        }catch(Exception $ex){
            return response()->json([
                'lSuccess' => false,
                'cMensaje' => $ex->getMessage(),
            ]);
        }
    }
}
