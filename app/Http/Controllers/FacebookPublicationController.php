<?php
namespace App\Http\Controllers;

use App\{Categorias, Producto, FacebookPublication, FacebookPublicationSetting, FacebookPublicationSlot};
use App\Services\{FacebookCatalog, FacebookPublisher, FacebookPhotoClient};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FacebookPublicationController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'permission:manage_facebook']);
        $this->middleware('permission:publish_facebook')->only(['publish', 'review']);
    }

    public function index(FacebookPhotoClient $client, Request $request)
    {
        $slots = FacebookPublicationSlot::orderBy('id')->get();
        $manualProducts = [];
        foreach ($slots as $slot) {
            $ids = array_slice(array_map('intval', (array) old('slots.'.$slot->id.'.product_ids', $slot->productIds())), 0, FacebookPublicationSlot::MAX_PRODUCTS);
            $found = Producto::whereIn('id', $ids)->get()->keyBy('id');
            $manualProducts[$slot->id] = array_map(function ($id) use ($found) {
                $p = $found->get($id);
                return ['id' => $id, 'label' => $p ? $p->descripcion.' · '.$p->codigo_barras : '#'.$id.' (ya no disponible)'];
            }, $ids);
        }
        return view('facebook.index', [
            'settings' => FacebookPublicationSetting::findOrFail(1),
            'messageTemplates' => \App\FacebookMessageTemplate::orderBy('name')->get(['id', 'name', 'occasion']),
            'slots' => $slots, 'manualProducts' => $manualProducts,
            'categories' => Categorias::where('lActivo', 1)->orderBy('cNombreCategoria')->get(),
            'materials' => \App\Materiales::where('lActivo', 1)->orderBy('cNombreMaterial')->get(),
            'history' => $this->paginatedHistory($request),
            'ready' => $client->ready(), 'uncertain' => FacebookPublication::where('status', 'uncertain')->exists(),
            'hasFirst' => FacebookPublication::hasFirstManual(),
            'automationAlerts' => app(\App\Services\FacebookAutomationReport::class)->alerts(),
            'weeklySummary' => app(\App\Services\FacebookAutomationReport::class)->summary(now()->timezone('America/Mexico_City')->startOfDay()->subDays(6)->utc(), now()),
            'weeklyReports' => DB::table('facebook_automation_reports')->where('report_key','like','week:%')->orderBy('report_key','desc')->limit(8)->get(),
        ]);
    }

    private function paginatedHistory(Request $request)
    {
        $data = $request->validate(['history_page' => 'nullable|integer|min:1', 'history_per_page' => 'nullable|integer|in:10,20,50,100']);
        $size = (int) ($data['history_per_page'] ?? 10);
        return FacebookPublication::with(['items','video'])->where('status', '!=', 'draft')->latest('id')
            ->paginate($size, ['*'], 'history_page')->withPath(route('facebook.history'))
            ->appends(['history_per_page' => $size])->fragment('fb-history');
    }

    public function history(Request $request)
    {
        $history = $this->paginatedHistory($request);
        if (!$request->ajax()) return redirect()->to(route('facebook.index').'?'.http_build_query([
            'history_page' => $history->currentPage(), 'history_per_page' => $history->perPage(),
        ]).'#fb-history');
        return response()->view('facebook.history', ['history' => $history])->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, FacebookPhotoClient $client)
    {
        $data = $request->validate([
            'enabled' => 'required|boolean', 'show_price' => 'required|boolean',
            'recent_days' => 'required|integer|min:1|max:365', 'new_days' => 'required|integer|min:1|max:365',
            'template' => 'required|string|max:2000', 'slots' => 'required|array|size:3',
            'post_template' => 'sometimes|required|string|max:2000',
            'slots.*.time' => 'required|date_format:H:i', 'slots.*.rule' => 'required|in:newest,category,unseen,varied,mixed,expensive,smart,manual',
            'slots.*.template_ids' => 'nullable|array|max:100',
            'slots.*.template_ids.*' => 'required|integer|exists:facebook_message_templates,id',
            'slots.*.destination' => 'sometimes|required|in:feed,story,both',
            'slots.*.story_count' => 'sometimes|required|integer|min:1|max:20',
            'slots.*.enabled' => 'required|boolean', 'slots.*.category_id' => 'nullable|integer|exists:categorias,id',
            'slots.*.product_count' => 'sometimes|required|integer|min:1|max:'.FacebookPublicationSlot::MAX_PRODUCTS,
            'slots.*.category_mode' => 'sometimes|required|in:all,selected',
            'slots.*.category_ids' => 'nullable|array|max:200',
            'slots.*.category_ids.*' => 'required|integer|min:1|exists:categorias,id',
            'slots.*.material_mode' => 'sometimes|required|in:all,selected',
            'slots.*.material_ids' => 'nullable|array|max:200',
            'slots.*.material_ids.*' => 'required|integer|min:1|exists:materiales,id',
            'slots.*.product_ids' => 'nullable|array|max:'.FacebookPublicationSlot::MAX_PRODUCTS,
            'slots.*.product_ids.*' => 'required|integer|min:1|exists:productos,id',
        ]);
        app(\App\Services\FacebookTemplateValidator::class)->validate($data['template'], $data['post_template'] ?? null);
        $ids = FacebookPublicationSlot::orderBy('id')->pluck('id')->map(function ($id) { return (int) $id; })->all();
        $given = array_map('intval', array_keys($data['slots'])); sort($given);
        if ($given !== $ids) abort(422);
        $times = [];
        foreach ($data['slots'] as $slot) {
            if (isset($slot['destination']) && $slot['destination'] !== 'feed' && !app(\App\Services\FacebookStoryImage::class)->available()) {
                throw ValidationException::withMessages(['slots'=>'Para generar historias instala PHP GD con soporte FreeType en el servidor.']);
            }
            if (($slot['material_mode'] ?? null) === 'selected' && empty($slot['material_ids'])) {
                throw ValidationException::withMessages(['slots' => 'Marca al menos un material o elige Todos los materiales.']);
            }
            if (!empty($slot['product_ids']) && count($slot['product_ids']) !== count(array_unique(array_map('intval', $slot['product_ids'])))) {
                throw ValidationException::withMessages(['slots' => 'No repitas una pieza dentro del mismo horario.']);
            }
            if ($slot['rule'] === 'manual' && empty($slot['product_ids'])) {
                throw ValidationException::withMessages(['slots' => 'Elige entre 1 y 20 productos para la selección manual.']);
            }
            if (($slot['category_mode'] ?? null) === 'selected' && empty($slot['category_ids'])) {
                throw ValidationException::withMessages(['slots' => 'Marca al menos una categoría o elige Todas las categorías.']);
            }
            if (!$slot['enabled']) continue;
            if (in_array($slot['time'], $times)) throw ValidationException::withMessages(['slots' => 'Los horarios activos deben ser diferentes.']);
            $times[] = $slot['time'];
        }
        DB::transaction(function () use ($data, $client, $request) {
            $settings = FacebookPublicationSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            if ($data['enabled'] && (!$request->user()->hasPermission('publish_facebook') || !$client->ready()
                || !FacebookPublication::hasFirstManual())) {
                throw ValidationException::withMessages(['enabled' => 'Para activar: configura el servidor y realiza la primera publicación manual. Necesitas el permiso de publicar.']);
            }
            $settings->update(collect($data)->except('slots')->all());
            foreach ($data['slots'] as $id => $slot) {
                $storedSlot = FacebookPublicationSlot::findOrFail($id);
                if (!isset($slot['material_mode']) && !array_key_exists('material_ids', $slot)) $slot['material_ids'] = $storedSlot->materialIds();
                if (isset($slot['material_mode']) || array_key_exists('material_ids', $slot)) {
                    $slot['material_ids'] = ($slot['material_mode'] ?? null) === 'all' ? [] : array_values(array_unique(array_map('intval', $slot['material_ids'] ?? [])));
                }
                if (isset($slot['category_mode']) || array_key_exists('category_ids', $slot)) {
                    $slot['category_ids'] = ($slot['category_mode'] ?? null) === 'all' ? [] : array_values(array_unique(array_map('intval', $slot['category_ids'] ?? [])));
                    $slot['category_id'] = count($slot['category_ids']) === 1 ? $slot['category_ids'][0] : null;
                } else {
                    // Backward compatible with old forms/scripts that submit category_id.
                    if ($slot['rule'] !== 'category') $slot['category_id'] = null;
                    $slot['category_ids'] = !empty($slot['category_id']) ? [(int) $slot['category_id']] : [];
                }
                $slot['product_ids'] = $slot['rule'] === 'manual' ? array_values(array_map('intval', $slot['product_ids'])) : [];
                if ($slot['rule'] === 'manual') {
                    $slot['product_count'] = count($slot['product_ids']);
                    $selection = new FacebookPublicationSlot;
                    $selection->forceFill($slot);
                    if (!app(FacebookCatalog::class)->select($selection, $settings)) {
                        throw ValidationException::withMessages(['slots' => 'Una pieza manual no tiene existencias, foto válida o no coincide con las categorías y materiales elegidos. Revisa tu selección.']);
                    }
                }
                $slot['template_ids'] = array_values(array_unique(array_map('intval',$slot['template_ids'] ?? [])));
                $storedSlot->update(collect($slot)->only(['time', 'rule', 'enabled', 'category_id', 'category_ids', 'material_ids', 'product_count', 'product_ids', 'template_ids', 'destination', 'story_count'])->all());
            }
        });
        return redirect()->route('facebook.index')->with('mensaje', 'Configuración guardada. Zona horaria: America/Mexico_City.');
    }

    public function preview(Request $request, FacebookPublisher $publisher)
    {
        $data = $request->validate(['slot_id' => 'required|integer|exists:facebook_publication_slots,id']);
        $row = $publisher->preview(FacebookPublicationSlot::findOrFail($data['slot_id']), $request->user()->id);
        return redirect()->route('facebook.preview.show', $row->id);
    }

    public function products(Request $request, FacebookCatalog $catalog)
    {
        $data = $request->validate(['q' => 'required|string|min:2|max:100', 'category_ids' => 'nullable|array|max:200', 'category_ids.*' => 'integer|exists:categorias,id', 'material_ids' => 'nullable|array|max:200', 'material_ids.*' => 'integer|exists:materiales,id']);
        $query = Producto::with('imagenesAdicionales')->where('lActivo', 1)->where('existencia', '>', 0)
            ->where(function ($query) use ($data) { $query->where('descripcion', 'like', '%'.$data['q'].'%')->orWhere('codigo_barras', 'like', '%'.$data['q'].'%'); });
        if (!empty($data['category_ids'])) $query->whereIn('id_categoria', $data['category_ids']);
        if (!empty($data['material_ids'])) $query->whereIn('id_material', $data['material_ids']);
        $results = [];
        foreach ($query->orderBy('id', 'desc')->limit(100)->get() as $product) {
            if (!$catalog->photo($product)) continue;
            $results[] = ['id' => $product->id, 'label' => $product->descripcion.' · '.$product->codigo_barras, 'stock' => $product->existencia];
            if (count($results) === 30) break;
        }
        return response()->json(['products' => $results]);
    }
    public function replace(int $id,Request $request,FacebookPublisher $publisher) {
        $data=$request->validate(['product_ids'=>'required|array|min:1|max:20','product_ids.*'=>'required|integer|distinct','apply_schedule'=>'nullable|boolean']);
        if(!empty($data['apply_schedule'])) abort_unless($request->user()->hasPermission('publish_facebook'),403);
        $row=$publisher->replacePreview($id,(int)$request->user()->id,$data['product_ids'],!empty($data['apply_schedule']));
        return redirect()->route('facebook.preview.show',$row->id)->with('mensaje',!empty($data['apply_schedule'])?'Piezas sustituidas. La selección también se usará en el próximo envío de ese horario.':'Piezas sustituidas. Revisa la nueva vista previa antes de publicar.');
    }

    private function ownedPreview(int $id, Request $request): FacebookPublication
    {
        $row = FacebookPublication::with(['items','deliveries.items'])->findOrFail($id);
        if ($row->origin !== 'manual' || $row->user_id !== (int) $request->user()->id) abort(403);
        return $row;
    }

    public function show(int $id, Request $request, FacebookPhotoClient $client)
    {
        $row=$this->ownedPreview($id,$request);
        if ($row->parent_publication_id) return redirect()->route('facebook.preview.show',$row->parent_publication_id);
        return view('facebook.preview', ['preview' => $row, 'ready' => $client->ready()]);
    }

    public function photo(int $id, Request $request, FacebookCatalog $catalog)
    {
        $row = $this->ownedPreview($id, $request);
        if ($row->destination === 'story') {
            $path=app(\App\Services\FacebookStoryImage::class)->path($row);
            if (!$path || $request->filled('item')) abort(404);
            return response()->file($path,['Content-Type'=>'image/jpeg','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
        }
        $entry = $row;
        if ($row->items->isNotEmpty()) {
            $entry = $request->filled('item') ? $row->items->firstWhere('id', $request->input('item')) : $row->items->first();
            if (!$entry) abort(404);
        } elseif ($request->filled('item')) abort(404);
        $product = Producto::with('imagenesAdicionales')->findOrFail($entry->product_id);
        $photo = $catalog->photo($product);
        if (!$photo || $photo['name'] !== $entry->photo) abort(404);
        return response()->file($photo['path'], ['Content-Type' => $photo['mime'], 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function publish(int $id, Request $request, FacebookPublisher $publisher)
    {
        $data = $request->validate(['action' => 'required|in:simulate,live', 'confirmation' => 'required_if:action,live|in:PUBLICAR', 'target'=>'sometimes|required|in:feed,story,both']);
        $row = $publisher->publishPreview($id, (int) $request->user()->id, $data['action'] === 'simulate', $data['target'] ?? 'both');
        $message=FacebookPublication::LABELS[$row->status].'. '.$row->reason;
        if ($row->deliveries()->exists()) $message='Selección procesada. Revisa los resultados individuales. Los destinos no seleccionados conservan su estado y pueden enviarse mientras su vista previa siga vigente.';
        return redirect()->route('facebook.preview.show', $row->id)->with('mensaje', $message);
    }

    public function review(int $id, Request $request, FacebookPublisher $publisher)
    {
        $data = $request->validate([
            'result' => 'required|in:published,not_published', 'confirmed' => 'accepted',
            'facebook_id' => ['nullable', 'required_if:result,published', 'regex:/^[0-9]+(?:_[0-9]+)?$/D', 'max:100'],
        ]);
        $publisher->review($id, (int) $request->user()->id, $data['result'] === 'published' ? $data['facebook_id'] : null);
        return redirect()->route('facebook.index')->with('mensaje', 'Revisión guardada. Este envío no se reintentará.');
    }
}
