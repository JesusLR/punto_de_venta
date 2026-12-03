<?php
/*

  ____          _____               _ _           _
 |  _ \        |  __ \             (_) |         | |
 | |_) |_   _  | |__) |_ _ _ __ _____| |__  _   _| |_ ___
 |  _ <| | | | |  ___/ _` | '__|_  / | '_ \| | | | __/ _ \
 | |_) | |_| | | |  | (_| | |   / /| | |_) | |_| | ||  __/
 |____/ \__, | |_|   \__,_|_|  /___|_|_.__/ \__, |\__\___|
         __/ |                               __/ |
        |___/                               |___/

    Blog:       https://parzibyte.me/blog
    Ayuda:      https://parzibyte.me/blog/contrataciones-ayuda/
    Contacto:   https://parzibyte.me/blog/contacto/

    Copyright (c) 2020 Luis Cabrera Benito
    Licenciado bajo la licencia MIT

    El texto de arriba debe ser incluido en cualquier redistribucion
*/ ?>
<?php

namespace App\Http\Controllers;

use App\Producto;
use App\Categorias;
use App\Materiales;
use App\Proveedores;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Exception;
use Maatwebsite\Excel\Facades\Excel;
use App\Imports\importProductos;

class ProductosController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('permission:ver_productos')->only(['index', 'gridProductos', 'getProductos']);
        $this->middleware('permission:manage_products')->only(['create', 'store', 'editarProducto', 'update', 'actualizarRapido', 'cargarProductosExcell']);
        $this->middleware('permission:delete_products')->only(['deleteProducto', 'destroy']);
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $lstCategorias = Categorias::where('lActivo', 1)->get();
        $lstMateriales = Materiales::where('lActivo', 1)->get();
        $lstProveedores = Proveedores::where('lActivo', 1)->get();
        
        return view("productos.productos_index", [
            'lstCategorias' => $lstCategorias,
            'lstMateriales' => $lstMateriales,
            'lstProveedores' => $lstProveedores
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $lstCategorias = Categorias::where('lActivo', 1)->get();
        $lstMateriales = Materiales::where('lActivo', 1)->get();
        $lstProveedores = Proveedores::where('lActivo', 1)->get();

        return view("productos.productos_create", [
            'lstCategorias' => $lstCategorias,
            'lstMateriales' => $lstMateriales,
            'lstProveedores' => $lstProveedores
        ]);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $request->validate(['img' => 'nullable|image|mimes:jpeg,jpg,png,gif,webp|max:2048']);
        $producto = new Producto();
        $producto->codigo_barras = $request->codigo_barras;
        $producto->descripcion = $request->descripcion;
        $producto->precio_compra = $request->precio_compra;
        $producto->precio_venta = $request->precio_venta;
        $producto->existencia = $request->existencia;
        $producto->id_categoria = $request->id_categoria;
        $producto->id_material = $request->id_material;
        $producto->id_proveedor = $request->id_proveedor;
        $producto->lActivo = 1;
        $newImage = null;
        if ($request->hasFile('img')) {
            // Barcodes are reusable; filenames must never be shared by separate uploads.
            $newImage = 'producto_'.Str::uuid().'.'.$request->file('img')->extension();
            $request->file('img')->move(public_path('img/productos'), $newImage);
            $producto->img = $newImage;
        }

        try {
            $producto->save();
        } catch (\Throwable $exception) {
            if ($newImage) @unlink(public_path('img/productos/'.$newImage));
            throw $exception;
        }
        return redirect()->route("productos.index")->with("mensaje", "Producto guardado");
    }

    /**
     * Display the specified resource.
     *
     * @param \App\Producto $producto
     * @return \Illuminate\Http\Response
     */
    public function show(Producto $producto)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param \App\Producto $producto
     * @return \Illuminate\Http\Response
     */
    public function editarProducto($id)
    {
        $lstCategorias = Categorias::where('lActivo', 1)->get();
        $lstMateriales = Materiales::where('lActivo', 1)->get();
        $lstProveedores = Proveedores::where('lActivo', 1)->get();

        $producto = Producto::where('id', $id)->first();
        return view("productos.productos_edit", [
            "producto" => $producto,
            'lstCategorias' => $lstCategorias,
            'lstMateriales' => $lstMateriales,
            'lstProveedores' => $lstProveedores
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param \Illuminate\Http\Request $request
     * @param \App\Producto $producto
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Producto $producto)
    {
        $request->validate(['img' => 'nullable|image|mimes:jpeg,jpg,png,gif,webp|max:2048']);
        $producto = Producto::where('id', $producto->id)->first();
        $producto->codigo_barras = $request->codigo_barras;
        $producto->descripcion = $request->descripcion;
        $producto->precio_compra = $request->precio_compra;
        $producto->precio_venta = $request->precio_venta;
        $producto->existencia = $request->existencia;
        $producto->id_categoria = $request->id_categoria;
        $producto->id_material = $request->id_material;
        $producto->id_proveedor = $request->id_proveedor;

        $newImage = null;
        if ($request->hasFile('img')) {
            $newImage = 'producto_'.Str::uuid().'.'.$request->file('img')->extension();
            $request->file('img')->move(public_path('img/productos'), $newImage);
            $producto->img = $newImage;
        }

        try {
            $producto->save();
        } catch (\Throwable $exception) {
            if ($newImage) @unlink(public_path('img/productos/'.$newImage));
            throw $exception;
        }

        return redirect()->route("productos.index")->with("mensaje", "Producto actualizado");
    }

    /**
     * Update product fields from the quick edit modal.
     *
     * @param \App\Producto $producto
     * @return \Illuminate\Http\Response
     */
    public function actualizarRapido(Request $request, Producto $producto)
    {
        $data = $request->validate([
            'codigo_barras' => 'required|string|max:255',
            'precio_compra' => 'required|numeric|min:0|max:9999999.99|regex:/^\d+(\.\d{1,2})?$/',
            'precio_venta' => 'required|numeric|min:0|max:9999999.99|regex:/^\d+(\.\d{1,2})?$/',
            'existencia' => 'required|numeric|min:0|max:9999999.99|regex:/^\d+(\.\d{1,2})?$/',
            'img' => 'nullable|image|mimes:jpeg,jpg,png,gif,webp|max:2048',
        ]);

        $producto->fill(collect($data)->except('img')->all());
        $newImage = null;
        if ($request->hasFile('img')) {
            $newImage = 'producto_'.\Illuminate\Support\Str::uuid().'.'.$request->file('img')->extension();
            $request->file('img')->move(public_path('img/productos'), $newImage);
            $producto->img = $newImage;
        }

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($producto) {
                $producto->save();
            });
        } catch (\Throwable $exception) {
            if ($newImage) {
                @unlink(public_path('img/productos/'.$newImage));
            }
            throw $exception;
        }

        return response()->json(['lSuccess' => true, 'cMensaje' => 'Producto actualizado']);
    }

    public function destroy(Producto $producto)
    {
        $producto->delete();
        return redirect()->route("productos.index")->with("mensaje", "Producto eliminado");
    }

    public function gridProductos(Request $request){
        try{
            $lstProductos = [];

            $productos = Producto::query()->with(['Proveedores', 'Materiales', 'Categorias', 'imagenesAdicionales'])->select('productos.*')
                ->selectSub(\Illuminate\Support\Facades\DB::table('reparacion_productos as rp')
                    ->join('reparaciones as r', 'r.id', '=', 'rp.reparacion_id')
                    ->whereColumn('rp.producto_id', 'productos.id')->where('r.estado', 'EN_REPARACION')
                    ->selectRaw('COALESCE(SUM(rp.cantidad), 0)'), 'unidades_reparacion');

            $offset = (int) $request->input('offset', 0);
            $limit = (int) $request->input('limit', 10);

            switch($request->cTipoBusqueda){
                case 'T':
                    $productos->where('lActivo', 1);
                break;
                case 'B':
                    $productos->where('lActivo', 1)->where('existencia', '>', 4);
                break;
                case 'R':
                    $productos->where('lActivo', 1)->where('existencia', '<', 1);
                break;
                case 'N':
                    $productos->where('lActivo', 1)->where('existencia', '>', 0)->where('existencia', '<', 4);
                break;
                case 'F':
                    $productos->where('lActivo', 1)->where('img', NULL);
                break;
            }

            switch($request->cTipoBusquedaProveedor){
                case 'T':
                    $productos->where('lActivo', '>=', 0);
                break;
                case 0:
                    $productos->where('id_proveedor', 0);
                break;
                default:
                    $productos->where('id_proveedor', $request->cTipoBusquedaProveedor);
                break;
            }

            switch($request->cTipoBusquedaMaterial){
                case 'T':
                    $productos->where('id_material', '>=', 0);
                break;
                case 0:
                    $productos->where('id_material', 0);
                break;
                default:
                    $productos->where('id_material', $request->cTipoBusquedaMaterial);
                break;
            }

            switch($request->cTipoBusquedaCategoria){
                case 'T':
                    $productos->where('id_categoria', '>=', 0);
                break;
                case 0:
                    $productos->where('id_categoria', 0);
                break;
                default:
                    $productos->where('id_categoria', $request->cTipoBusquedaCategoria);
                break;
            }

            $search = trim((string) $request->input('search', ''));
            if ($search !== '') {
                $productos->where(function ($q) use ($search) {
                    $q->where('codigo_barras', 'like', '%' . $search . '%')
                      ->orWhere('descripcion', 'like', '%' . $search . '%');
                });
            }

            $total = (clone $productos)->count();

            $productos = $productos
                ->orderBy('id', 'desc')
                ->offset($offset)
                ->limit($limit)
                ->get();

            foreach($productos as $producto){
                $lstProductos[] = array (
                    "id" => $producto->id,
                    "codigo_barras" => $producto->codigo_barras,
                    "descripcion" => $producto->descripcion,
                    "precio_compra" => $producto->precio_compra,
                    "precio_venta" => $producto->precio_venta,
                    "existencia" => $producto->existencia,
                    "unidades_reparacion" => (int) $producto->unidades_reparacion,
                    "imagenes_adicionales" => $producto->imagenesAdicionales->pluck('archivo')->all(),
                    "img" => $producto->img,
                    "lActivo" => $producto->lActivo,
                    "proveedor" => ($producto->id_proveedor == 0 || !$producto->Proveedores) ? "N/A" : $producto->Proveedores->cNombreProveedor,
                    "id_proveedor" => $producto->id_proveedor,
                    "material" => ($producto->id_material == 0 || !$producto->Materiales) ? "N/A" : $producto->Materiales->cNombreMaterial,
                    "id_material" => $producto->id_material,
                    "categoria" => ($producto->id_categoria == 0 || !$producto->Categorias) ? "N/A" : $producto->Categorias->cNombreCategoria,
                    "id_categoria" => $producto->id_categoria,
                    // "material" => $producto->codigo_barras,
                    // "categoria" => $producto->codigo_barras,
                );
            }

            return response()->json([
                'rows' => $lstProductos,
                'total' => $total,
            ]);

        }catch(Exception $ex){
            return response()->json([
                'lSuccess' => false,
                'cMensaje' => $ex->getMessage(),
            ]);
        }
    }

    public function getProductos(){
        try{

            return  Producto::where('lActivo', 1)->get();

        }catch(Exception $ex){
            return response()->json([
                'lSuccess' => false,
                'cMensaje' => $ex->getMessage(),
            ]);
        }
    }

    public function deleteProducto(Request $request){
        try{

            $producto = Producto::where('id', $request->id)->first();
            $producto->lActivo = 0;
            $producto->save();

            return response()->json([
                'lSuccess' => true,
                'cMensaje' => 'Producto eliminado!',
            ]);

        }catch(Exception $ex){
            return response()->json([
                'lSuccess' => false,
                'cMensaje' => $ex->getMessage(),
            ]);
        }
    }

    public function cargarProductosExcell(Request $request){
        try{

            $request->validate([
                'fileExcell' => 'required|mimes:xlsx,xls'
            ]);

            $file = $request->file('fileExcell');

            // Usar la clase de importación
            Excel::import(new importProductos, $file);


            return response()->json([
                'lSuccess' => true,
                'cMensaje' => 'Producto creados con exito',
            ]);

        }catch(Exception $ex){
            return response()->json([
                'lSuccess' => false,
                'cMensaje' => $ex->getMessage(),
            ]);
        }
    }
}
