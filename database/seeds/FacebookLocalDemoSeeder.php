<?php

use App\{Producto, FacebookPublicationSetting, FacebookPublicationSlot};
use App\Services\FacebookCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class FacebookLocalDemoSeeder extends Seeder
{
    public function run()
    {
        // Deliberately limited to this Windows/Laragon development environment, never Ubuntu.
        $connection = DB::connection();
        $host = (string) $connection->getConfig('host');
        if (PHP_OS_FAMILY !== 'Windows' || !app()->environment('local') || $connection->getDriverName() !== 'mysql'
            || !in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            throw new \RuntimeException('Los datos de prueba solo se permiten en Windows, APP_ENV=local y MySQL local.');
        }
        $sources = [];
        $catalog = app(FacebookCatalog::class);
        Producto::with(['imagenesAdicionales', 'Categorias'])->where('lActivo', 1)->where('codigo_barras', 'not like', 'FB-DEMO-%')
            ->orderBy('id', 'desc')->chunk(100, function ($products) use (&$sources, $catalog) {
                foreach ($products as $product) {
                    if ($photo = $catalog->photo($product)) $sources[] = [$product, $photo];
                    if (count($sources) >= 8) return false;
                }
            });
        if (!$sources) throw new \RuntimeException('No hay fotos JPEG/PNG válidas en el catálogo local para preparar las pruebas.');
        $created = DB::transaction(function () use ($sources, $catalog) {
            FacebookPublicationSetting::whereKey(1)->update(['enabled' => false]);
            $created = 0;
            for ($index = 0; $index < 8; $index++) {
                $code = 'FB-DEMO-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT);
                $existing = Producto::where('codigo_barras', $code)->first();
                if ($existing) {
                    // Upgrade an existing demo that shares a file, without changing user-edited demos.
                    if (strpos($existing->descripcion, 'PRUEBA LOCAL ') === 0 && strpos((string) $existing->img, 'fb_demo_') !== 0
                        && ($photo = $catalog->photo($existing))) {
                        $existing->img = $this->copyPhoto($photo, $index + 1);
                        $existing->save();
                    }
                    continue;
                }
                [$source, $photo] = $sources[$index % count($sources)];
                $product = $source->replicate();
                $product->setRelations([]);
                $product->codigo_barras = $code;
                $product->descripcion = 'PRUEBA LOCAL '.($index + 1).' · '.mb_substr($source->descripcion, 0, 210);
                $product->img = $this->copyPhoto($photo, $index + 1);
                $product->existencia = $index === 6 ? 0 : ($index % 3) + 1;
                $product->lActivo = $index === 7 ? 0 : 1;
                $product->created_at = now()->subDays($index === 5 ? 45 : $index);
                $product->updated_at = now();
                $product->save();
                $created++;
            }
            FacebookPublicationSlot::whereKey(1)->update(['product_count' => 3]);
            $category = $sources[0][0]->Categorias;
            if ($category && $category->lActivo) FacebookPublicationSlot::whereKey(2)->update(['category_id' => $category->id, 'category_ids' => [$category->id], 'product_count' => 3]);
            return $created;
        });
        if ($this->command) $this->command->info('Productos de prueba creados: '.$created.'. Códigos FB-DEMO-001 a FB-DEMO-008. Automatización pausada. No se contactó a Meta.');
    }

    private function copyPhoto(array $photo, int $index): string
    {
        $name = 'fb_demo_'.$index.'_'.substr($photo['hash'], 0, 20).($photo['mime'] === 'image/jpeg' ? '.jpg' : '.png');
        $destination = public_path('img/productos/'.$name);
        if (!is_file($destination) && !copy($photo['path'], $destination)) throw new \RuntimeException('No se pudo copiar una foto de prueba.');
        return $name;
    }
}
