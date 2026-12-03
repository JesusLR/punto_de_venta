<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema, DB};

class AddFacebookPostTemplate extends Migration
{
    public function up()
    {
        Schema::table('facebook_publication_settings', function (Blueprint $t) { $t->text('post_template')->nullable(); });
        DB::table('facebook_publication_settings')->where('id', 1)->update([
            'post_template' => "✨ Pequeños detalles, momentos especiales.\n\nEncuentra una joya que hable de ti o ese regalo que diga lo que sientes. 💍\n\nMira las fotos y descubre tu favorita. Para más información, escríbenos; será un gusto ayudarte. 💬\n\nMás piezas en nuestro catálogo:\n{catalogo}\n\n{tienda} 💛",
            'template' => "✨ {descripcion}\n\nMaterial: {material}\n{precio}\n\n💬 ¿Te gustó esta pieza? Escríbenos y menciona el código {codigo}.\n\n🔎 Conoce esta pieza en nuestro catálogo:\n{enlace}",
        ]);
        DB::table('facebook_publications')->where('status', 'draft')->update([
            'status' => 'skipped', 'reason' => 'Las plantillas de publicación y fotos cambiaron. Genera otra vista previa.',
        ]);
    }

    public function down()
    {
        Schema::table('facebook_publication_settings', function (Blueprint $t) { $t->dropColumn('post_template'); });
    }
}
