<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AboutController;
use App\Http\Controllers\HomeController;

Route::get('/', function () {
    return redirect()->route("inicio");
});
// Route::get('/', function () {
//     return redirect()->route("home");
// });
Route::get("/acerca-de", function () {
    return view("misc.acerca_de");
})->name("acerca_de.index");
Route::get("/soporte", function(){
    return redirect("https://parzibyte.me/blog/contrataciones-ayuda/");
})->name("soporte.index");

Auth::routes([
    "reset" => false,// no pueden olvidar contraseña
]);

        Route::get('/home', 'HomeController@index')->name('home');
        Route::get('/home/whatsapp-status', 'HomeChannelsController@whatsapp')->name('home.whatsapp-status');
        Route::get('/home/facebook-status', 'HomeChannelsController@facebook')->name('home.facebook-status');
        Route::get('/inicio', 'HomeController@inicio')->name('inicio');
        Route::get('/portada/imagenes/{archivo}', 'HomepageImageController@show')->where('archivo', '[A-Za-z0-9._-]+')->name('homepage.image');
        // Permitir logout con petición get
        Route::get("/logout", function () {
            Auth::logout();
            return redirect()->route("home");
        })->name("logout");


        Route::middleware("auth")
            ->group(function () {
                Route::get('/catalogo/descargar', 'CatalogoController@descargarPdf')->name('catalogo.descargar');
                Route::get('/catalogo/opciones-pdf', 'CatalogoController@opcionesPdf')->name('catalogo.opciones-pdf');
                Route::get('/facebook/publicaciones', 'FacebookPublicationController@index')->name('facebook.index');
                Route::get('/facebook/publicaciones/videos', 'FacebookVideoController@index')->name('facebook.videos');
                Route::post('/facebook/publicaciones/videos', 'FacebookVideoController@store')->name('facebook.videos.store');
                Route::get('/facebook/publicaciones/videos/{id}', 'FacebookVideoController@show')->name('facebook.videos.show');
                Route::post('/facebook/publicaciones/videos/{id}/publicar', 'FacebookVideoController@publish')->name('facebook.videos.publish');
                Route::post('/facebook/publicaciones/videos/{id}/cambiar-piezas', 'FacebookVideoController@replace')->name('facebook.videos.replace');
                Route::get('/facebook/publicaciones/videos/{id}/estado', 'FacebookVideoController@status')->name('facebook.videos.status');
                Route::get('/facebook/publicaciones/videos/{id}/archivo', 'FacebookVideoController@file')->name('facebook.videos.file');
                Route::get('/facebook/publicaciones/calendario', 'FacebookEditorialController@index')->name('facebook.calendar');
                Route::post('/facebook/publicaciones/calendario', 'FacebookEditorialController@store')->name('facebook.calendar.store');
                Route::post('/facebook/publicaciones/calendario/{id}/estado', 'FacebookEditorialController@state')->name('facebook.calendar.state');
                Route::post('/facebook/publicaciones/calendario/{id}/videos', 'FacebookEditorialController@videos')->name('facebook.calendar.videos');
                Route::post('/facebook/publicaciones/calendario/dias/{id}', 'FacebookEditorialController@updateDay')->name('facebook.calendar.day');
                Route::post('/facebook/publicaciones/calendario/dias/{id}/formato', 'FacebookEditorialController@format')->name('facebook.calendar.format');
                Route::post('/facebook/publicaciones/calendario/dias/{id}/preview', 'FacebookEditorialController@preview')->name('facebook.calendar.preview');
                Route::get('/facebook/publicaciones/historial', 'FacebookPublicationController@history')->name('facebook.history');
                Route::get('/facebook/publicaciones/plantillas', 'FacebookMessageTemplateController@index')->name('facebook.templates.index');
                Route::get('/facebook/publicaciones/plantillas/crear', 'FacebookMessageTemplateController@create')->name('facebook.templates.create');
                Route::post('/facebook/publicaciones/plantillas', 'FacebookMessageTemplateController@store')->name('facebook.templates.store');
                Route::get('/facebook/publicaciones/plantillas/{id}/editar', 'FacebookMessageTemplateController@edit')->name('facebook.templates.edit');
                Route::get('/facebook/publicaciones/plantillas/{id}', 'FacebookMessageTemplateController@show')->name('facebook.templates.show');
                Route::put('/facebook/publicaciones/plantillas/{id}', 'FacebookMessageTemplateController@update')->name('facebook.templates.update');
                Route::delete('/facebook/publicaciones/plantillas/{id}', 'FacebookMessageTemplateController@destroy')->name('facebook.templates.destroy');
                Route::get('/facebook/publicaciones/productos', 'FacebookPublicationController@products')->name('facebook.products');
                Route::post('/facebook/publicaciones', 'FacebookPublicationController@save')->name('facebook.save');
                Route::post('/facebook/publicaciones/preview', 'FacebookPublicationController@preview')->name('facebook.preview');
                Route::get('/facebook/publicaciones/preview/{id}', 'FacebookPublicationController@show')->name('facebook.preview.show');
                Route::post('/facebook/publicaciones/preview/{id}/cambiar-piezas', 'FacebookPublicationController@replace')->name('facebook.preview.replace');
                Route::get('/facebook/publicaciones/preview/{id}/foto', 'FacebookPublicationController@photo')->name('facebook.preview.photo');
                Route::post('/facebook/publicaciones/preview/{id}/publicar', 'FacebookPublicationController@publish')->name('facebook.publish');
                Route::post('/facebook/publicaciones/{id}/revisar', 'FacebookPublicationController@review')->name('facebook.review');
                Route::resource("clientes", "ClientesController");
                Route::resource("usuarios", "UserController")->parameters(["usuarios" => "user"]);
                Route::resource("productos", "ProductosController");
                Route::get("/ventas/ticket/{id}", "VentasController@ticket")->name("ventas.ticket");
                Route::get("/ventas/pdf/{id}", "VentasController@pdf")->name("ventas.pdf");
                Route::resource("ventas", "VentasController");
                Route::get("/vender", "VenderController@index")->name("vender.index");
                Route::post("/vender/cliente-rapido", "VenderController@crearClienteRapido")->name("vender.crearClienteRapido");
                Route::post("/productoDeVenta", "VenderController@agregarProductoVenta")->name("agregarProductoVenta");
                Route::delete("/productoDeVenta", "VenderController@quitarProductoDeVenta")->name("quitarProductoDeVenta");
                Route::post("/precioProductoVenta", "VenderController@actualizarPrecioProductoVenta")->name("actualizarPrecioProductoVenta");
                Route::post("/terminarOCancelarVenta", "VenderController@terminarOCancelarVenta")->name("terminarOCancelarVenta");

                // Finanzas
                // Reparaciones internas
                Route::get('/reparaciones/clientes', 'ReparacionesExternasController@clientes')->name('reparaciones.clientes');
                Route::post('/reparaciones/externas', 'ReparacionesExternasController@store')->name('reparaciones.externas.store');
                Route::get('/reparaciones/{reparacion}/externa/editar', 'ReparacionesExternasController@edit')->name('reparaciones.externas.edit');
                Route::post('/reparaciones/{reparacion}/externa', 'ReparacionesExternasController@update')->name('reparaciones.externas.update');
                Route::get('/reparaciones/{reparacion}/imagenes/{imagen}', 'ReparacionesExternasController@imagen')->name('reparaciones.imagen');
                Route::get('/reparaciones/{reparacion}/pdf', 'ReparacionesExternasController@pdf')->name('reparaciones.pdf');
                Route::get('/reparaciones', 'ReparacionesController@index')->name('reparaciones.index');
                Route::get('/reparaciones/productos', 'ReparacionesController@productos')->name('reparaciones.productos');
                Route::post('/reparaciones', 'ReparacionesController@store')->name('reparaciones.store');
                Route::post('/reparaciones/{reparacion}/entregar', 'ReparacionesController@entregar')->name('reparaciones.entregar');
                Route::post('/reparaciones/{reparacion}/nombre', 'ReparacionesController@cambiarNombre')->name('reparaciones.nombre');
                Route::post('/reparaciones/{reparacion}/cancelar', 'ReparacionesController@cancelar')->name('reparaciones.cancelar');

                Route::get('/finanzas', 'FinanzasController@index')->name('finanzas.index');
                Route::get('/finanzas/excel', 'FinanzasController@exportExcel')->name('finanzas.excel');
                Route::post('/finanzas/egresos', 'FinanzasController@store')->name('finanzas.store');
                Route::delete('/finanzas/egresos/{id}', 'FinanzasController@destroy')->name('finanzas.destroy');
                Route::post('/finanzas/ingresos', 'FinanzasController@storeIngreso')->name('finanzas.storeIngreso');
                Route::delete('/finanzas/ingresos/{id}', 'FinanzasController@destroyIngreso')->name('finanzas.destroyIngreso');

                // Apartados
                Route::get("/apartados", "ApartadosController@index")->name("apartados.index");
                Route::post("/apartados/abonar", "ApartadosController@abonar")->name("apartados.abonar");
                Route::post("/apartados/eliminar-abono", "ApartadosController@eliminarAbono")->name("apartados.eliminarAbono");
                Route::post("/apartados/editar-fecha-abono", "ApartadosController@editarFechaAbono")->name("apartados.editarFechaAbono");
                Route::post("/apartados/agregar-producto", "ApartadosController@agregarProducto")->name("apartados.agregarProducto");
                Route::post("/apartados/cancelar", "ApartadosController@cancelar")->name("apartados.cancelar");
                Route::post("/apartados/ejecutar", "ApartadosController@ejecutar")->name("apartados.ejecutar");
                Route::get("/apartados/pdf/{id}", "ApartadosController@pdf")->name("apartados.pdf");
                Route::get("/apartados/ver-productos/{id}", "ApartadosController@verProductos")->name("apartados.verProductos");
                Route::get("/apartados/ver-abonos/{id}", "ApartadosController@verAbonos")->name("apartados.verAbonos");
                Route::get("/apartados/detalle/{id}", "ApartadosController@detalle")->name("apartados.detalle");
                Route::post("/gridApartados/gridApartados", "ApartadosController@gridApartados")->name("gridApartados");
                Route::post("/apartados/cambiarNombre", "ApartadosController@cambiarNombre")->name("apartados.cambiarNombre");
                Route::post("/apartados/openWA", "ApartadosController@openWA")->name("apartados.openWA");
                Route::get("/api/notificaciones", "HomeController@obtenerNotificaciones")->name("notificaciones.api");
                Route::post("/api/notificaciones/marcar-leida", "HomeController@marcarNotificacionLeida")->name("notificaciones.marcarLeida");

                //Productos
                Route::post('/productos/modal', 'ProductoModalController@store')->name('productos.modal.store');
                Route::post('/productos/{producto}/modal', 'ProductoModalController@update')->name('productos.modal.update');
                Route::post('/productos/{producto}/edicion-rapida', 'ProductosController@actualizarRapido')->name('productos.actualizarRapido');
                Route::post("/gridProductos", "ProductosController@gridProductos")->name("gridProductos");
                Route::get("/editarProducto/{id}", "ProductosController@editarProducto")->name("productos.editarProducto");
                Route::post("/deleteProducto", "ProductosController@deleteProducto")->name("deleteProducto");
                Route::get("/getProductos", "ProductosController@getProductos")->name("getProductos");
                Route::post("/cargarProductosExcell", "ProductosController@cargarProductosExcell")->name("cargarProductosExcell");

                //Ventas
                Route::post("/gridVentas", "VentasController@gridVentas")->name("gridVentas");
                Route::post("/saveNombreVenta", "VentasController@saveNombreVenta")->name("saveNombreVenta");
                Route::post("/ventas/enviar-pdf-whatsapp", "VentasController@enviarPdfWhatsapp")->name("ventas.enviarPdfWhatsapp");
                

                //Estadisticas
                Route::resource("estadisticas", "EstadisticasController");
                Route::post("/gridEstadisticas", "EstadisticasController@gridEstadisticas")->name("gridEstadisticas");
                Route::post("/graficaVentas", "EstadisticasController@graficaVentas")->name("graficaVentas");
                Route::post("/estadisticas/productos-filtro", "EstadisticasController@productosVendidosFiltro")->name("estadisticas.productosFiltro");
                Route::get("/analytics", function () {
                    return view("estadisticas.analytics");
                })->name("analytics.index")->middleware("permission:view_statistics");

                //Proveedores
                Route::resource("proveedores", "ProveedoresController");
                Route::post("/gridProveedores", "ProveedoresController@gridProveedores")->name("gridProveedores");
                Route::post("/saveProveedores", "ProveedoresController@saveProveedores")->name("saveProveedores");
                Route::post("/deleteProveedor", "ProveedoresController@deleteProveedor")->name("deleteProveedor");
                Route::get("/getProveedor/{id}", "ProveedoresController@getProveedor")->name("getProveedor");

                //Categorias
                Route::resource("categorias", "CategoriasController");
                Route::post("/gridCategorias", "CategoriasController@gridCategorias")->name("gridCategorias");
                Route::post("/saveCategorias", "CategoriasController@saveCategorias")->name("saveCategorias");
                Route::post("/deleteCategoria", "CategoriasController@deleteCategoria")->name("deleteCategoria");
                Route::get("/getCategoria/{id}", "CategoriasController@getCategoria")->name("getCategoria");

                //Roles y Permisos
                Route::resource("roles", "RoleController");

                //Materiales
                Route::resource("materiales", "MaterialesController");
                Route::post("/gridMateriales", "MaterialesController@gridMateriales")->name("gridMateriales");
                Route::post("/saveMateriales", "MaterialesController@saveMateriales")->name("saveMateriales");
                Route::post("/deleteMaterial", "MaterialesController@deleteMaterial")->name("deleteMaterial");
                Route::get("/getMaterial/{id}", "MaterialesController@getMaterial")->name("getMaterial");

                // Configuración de Portada
                Route::middleware('permission:manage_homepage')->group(function() {
                    Route::get('/configuracion-portada', 'HomepageSettingController@index')->name('homepage.settings.index');
                    Route::post('/configuracion-portada/update', 'HomepageSettingController@update')->name('homepage.settings.update');
                });

                // Configuración General
                Route::middleware('permission:manage_general_settings')->group(function() {
                    Route::get('/configuracion-general', 'GeneralSettingController@index')->name('general.settings.index');
                    Route::post('/configuracion-general/update', 'GeneralSettingController@update')->name('general.settings.update');
                    Route::post('/configuracion-general/egresos-automaticos', 'GeneralSettingController@storeEgresoAutomatico')->name('general.egresos_automaticos.store');
                    Route::delete('/configuracion-general/egresos-automaticos/{id}', 'GeneralSettingController@destroyEgresoAutomatico')->name('general.egresos_automaticos.destroy');
                });

                // Typebot: opt-in conversations, separate from the legacy automatic bot.
                Route::get('/whatsapp/typebot', 'WhatsAppTypebotController@index')->name('whatsapp.typebot.index');
                Route::post('/whatsapp/typebot', 'WhatsAppTypebotController@save')->name('whatsapp.typebot.save');
                Route::post('/whatsapp/typebot/state', 'WhatsAppTypebotController@state')->name('whatsapp.typebot.state');
                Route::post('/whatsapp/typebot/exclude', 'WhatsAppTypebotController@exclude')->name('whatsapp.typebot.exclude');
                Route::post('/whatsapp/typebot/webhook', 'WhatsAppTypebotController@webhook')->name('whatsapp.typebot.webhook');
                // WhatsApp Chatbot & Live Chat
                Route::get('/whatsapp/chat', 'WhatsAppSettingController@indexChat')->name('whatsapp.chat.index');
                Route::get('/whatsapp/chat/conversations', 'WhatsAppSettingController@getConversations')->name('whatsapp.chat.conversations');
                Route::get('/whatsapp/chat/productos', 'WhatsAppSettingController@getProductsAjax')->name('whatsapp.chat.products');
                Route::get('/whatsapp/chat/{id}/messages', 'WhatsAppSettingController@getMessages')->name('whatsapp.chat.messages');
                Route::post('/whatsapp/chat/send', 'WhatsAppSettingController@sendMessage')->name('whatsapp.chat.send');
                Route::post('/whatsapp/chat/toggle-bot', 'WhatsAppSettingController@toggleBotStatus')->name('whatsapp.chat.toggleBot');
                Route::delete('/whatsapp/chat/{id}', 'WhatsAppSettingController@deleteConversation')->name('whatsapp.chat.delete');
                Route::get('/whatsapp/links', 'WhatsAppSettingController@indexLinks')->name('whatsapp.links.index');
                Route::get('/whatsapp/settings', 'WhatsAppSettingController@indexSettings')->name('whatsapp.settings.index');
                Route::post('/whatsapp/settings', 'WhatsAppSettingController@updateSettings')->name('whatsapp.settings.update');

                // WhatsApp Session Management Routes (AJAX)
                Route::get('/whatsapp/settings/sessions', 'WhatsAppSettingController@getSessionsAjax')->name('whatsapp.settings.sessions.list');
                Route::post('/whatsapp/settings/sessions/create', 'WhatsAppSettingController@createSessionAjax')->name('whatsapp.settings.sessions.create');
                Route::post('/whatsapp/settings/sessions/start', 'WhatsAppSettingController@startSessionAjax')->name('whatsapp.settings.sessions.start');
                Route::post('/whatsapp/settings/sessions/stop', 'WhatsAppSettingController@stopSessionAjax')->name('whatsapp.settings.sessions.stop');
                Route::get('/whatsapp/settings/sessions/{id}/qr', 'WhatsAppSettingController@getQrCodeAjax')->name('whatsapp.settings.sessions.qr');
                Route::post('/whatsapp/settings/sessions/active', 'WhatsAppSettingController@setActiveSessionAjax')->name('whatsapp.settings.sessions.active');

                Route::post('/about/upload-image', [AboutController::class, 'uploadImage'])->name('about.upload.image');
                Route::get('/gold-price', [HomeController::class, 'goldPrice'])->name('gold.price');
            });
