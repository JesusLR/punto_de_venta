<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema, DB};

class CreateFacebookMessageTemplates extends Migration
{
    public function up()
    {
        Schema::create('facebook_message_templates', function (Blueprint $t) {
            $t->engine = 'InnoDB';
            $t->bigIncrements('id');
            $t->string('name', 100);
            $t->string('occasion', 80)->nullable();
            $t->text('post_template');
            $t->text('template');
            $t->timestamps();
        });
        $main = [
            ['Selección de la joyería', 'General', "✨ Pequeños detalles, momentos especiales.\n\nEncuentra una joya que hable de ti o ese regalo que diga lo que sientes. 💍\n\nMira las fotos y cuéntanos cuál es tu favorita. Escríbenos; será un gusto ayudarte. 💬"],
            ['Detalles que brillan en Navidad', 'Navidad', "🎄 Esta Navidad, regala un detalle que hable por ti.\n\nUna joya puede acompañar esos momentos que se quedan en el corazón. Descubre las piezas de esta selección y encuentra tu favorita. ✨\n\n¿Ya tienes a alguien en mente? Escríbenos y te compartimos más información. 🎁"],
            ['Un detalle con mucho amor', 'San Valentín', "💖 Hay detalles que dicen mucho sin palabras.\n\nCelebra el amor, la amistad o el cariño que te tienes con una pieza que vaya contigo. Descubre nuestra selección. ✨\n\nCuéntanos cuál te gustó y con gusto te ayudamos. 💬"],
            ['Para alguien tan especial como mamá', 'Día de las Madres', "🌷 Un detalle para decir: gracias por tanto, mamá.\n\nDescubre una selección de joyas para acompañar un momento especial y expresar todo tu cariño. 💛\n\nMira las fotos y escríbenos para conocer más sobre tu pieza favorita. ✨"],
            ['Un regalo para celebrar', 'Cumpleaños y aniversarios', "🎁 Los momentos especiales merecen un detalle elegido con cariño.\n\nEncuentra una joya para celebrar un cumpleaños, un aniversario o simplemente sorprender a alguien especial. ✨\n\n¿Cuál regalarías? Escríbenos y te compartimos sus detalles. 💬"],
        ];
        foreach ($main as [$name, $occasion, $text]) {
            $emoji = $occasion === 'Navidad' ? '🎄' : ($occasion === 'San Valentín' ? '💖' : ($occasion === 'Día de las Madres' ? '🌷' : '✨'));
            DB::table('facebook_message_templates')->insert([
                'name' => $name, 'occasion' => $occasion,
                'post_template' => $text."\n\nMás piezas en nuestro catálogo:\n{catalogo}\n\n{tienda} 💛",
                'template' => $emoji." {descripcion}\n\nMaterial: {material}\n{precio}\n\n💬 ¿Te imaginas esta pieza para ti o para regalar? Escríbenos y menciona el código {codigo}.\n\n🔎 Conoce sus detalles:\n{enlace}",
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down()
    {
        Schema::dropIfExists('facebook_message_templates');
    }
}
