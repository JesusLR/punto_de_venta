<?php
namespace App\Http\Controllers;
use App\{FacebookVideo,FacebookPublicationSlot,FacebookPublicationSetting,HomepageSetting,Producto};
use App\Services\{FacebookCatalog,FacebookStoryImage};
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
class FacebookVideoController extends Controller
{
    public function __construct() {
        $this->middleware(['auth','permission:manage_facebook']);
        $this->middleware('permission:publish_facebook')->only('publish');
    }
    public function index(Request $request) {
        return view('facebook.videos',['slots'=>FacebookPublicationSlot::orderBy('id')->get(),
            'videos'=>FacebookVideo::where('user_id',$request->user()->id)->orderBy('id','desc')->paginate(10),
            'settings'=>FacebookPublicationSetting::findOrFail(1),'selectedSlot'=>(int)$request->query('slot_id',0)]);
    }
    public function store(Request $request,FacebookCatalog $catalog) {
        $data=$request->validate(['slot_id'=>'required|integer|exists:facebook_publication_slots,id','count'=>'required|integer|min:3|max:6']);
        if(!FacebookPublicationSetting::whereKey(1)->value('enabled')) throw ValidationException::withMessages(['video'=>'Activa la publicación automática antes de generar un video.']);
        if(!app(FacebookStoryImage::class)->available()) throw ValidationException::withMessages(['count'=>'Se requiere GD con soporte de fuentes para generar videos.']);
        if(FacebookVideo::where('user_id',$request->user()->id)->whereIn('status',['pending','rendering'])->exists())
            throw ValidationException::withMessages(['count'=>'Espera a que termine tu video pendiente antes de generar otro.']);
        $slot=FacebookPublicationSlot::findOrFail($data['slot_id']);
        $slot->product_count=$data['count'];
        if($slot->rule==='manual') $slot->product_ids=array_slice($slot->productIds(),0,(int)$data['count']);
        $settings=FacebookPublicationSetting::findOrFail(1); $settings->show_price=false;
        $selected=$catalog->select($slot,$settings);
        $items=array_slice($selected['items'] ?? [],0,(int)$data['count']);
        if(count($items)<(int)$data['count']) throw ValidationException::withMessages(['count'=>'No hay suficientes piezas con existencias y foto válida para esa selección. Ajusta el horario o la cantidad.']);
        $pieces=[];
        foreach($items as $item) {
            $p=Producto::with(['Categorias','Materiales','imagenesAdicionales'])->findOrFail($item['product_id']);
            $photo=$catalog->photo($p);
            if(!$photo || !$p->lActivo || $p->existencia<=0) throw ValidationException::withMessages(['count'=>'Cambió la disponibilidad de una pieza. Inténtalo nuevamente.']);
            $pieces[]=['id'=>$p->id,'name'=>$p->descripcion,'code'=>(string)$p->codigo_barras,'material'=>(string)optional($p->Materiales)->cNombreMaterial,
                'price'=>'','photo'=>$photo['name'],'hash'=>$photo['hash']];
        }
        $video=FacebookVideo::create(['user_id'=>$request->user()->id,'status'=>'pending','directory'=>(string)Str::uuid(),
            'selection_slot_id'=>$slot->id,
            'pieces'=>$pieces,'brand'=>mb_substr(config('app.name'),0,100),'phone'=>mb_substr((string)HomepageSetting::getValue('contact_phone',''),0,40)]);
        return redirect()->route('facebook.videos.show',$video->id);
    }
    private function owned(int $id,Request $request): FacebookVideo {
        return FacebookVideo::where('user_id',$request->user()->id)->findOrFail($id);
    }
    public function show(int $id,Request $request) {
        $video=$this->owned($id,$request);$publisher=app(\App\Services\FacebookVideoPublisher::class);
        return view('facebook.video',['video'=>$video,'canPublishVideo'=>$publisher->canQueue($video),
            'videoCaption'=>$publisher->caption($video),'liveReady'=>app(\App\Services\FacebookPhotoClient::class)->ready(),
            'replacementSlots'=>FacebookPublicationSlot::orderBy('id')->get()]);
    }
    public function replace(int $id,Request $request,\App\Services\FacebookSelectionReplacement $replacement) {
        $data=$request->validate(['product_ids'=>'required|array|min:1|max:6','product_ids.*'=>'required|integer|distinct',
            'slot_id'=>'required|integer|exists:facebook_publication_slots,id']);
        $new=\Illuminate\Support\Facades\DB::transaction(function() use($id,$request,$data,$replacement) {
            FacebookPublicationSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            $video=FacebookVideo::where('user_id',$request->user()->id)->whereKey($id)->lockForUpdate()->firstOrFail();
            if($video->status!=='ready') throw ValidationException::withMessages(['replacement'=>'Espera a que termine la generación del video.']);
            $slot=FacebookPublicationSlot::findOrFail($data['slot_id']);$previous=$video->publication;
            $automatic=$previous && $previous->origin==='scheduled' && $previous->status==='preparing' && (int)$previous->slot_id===(int)$slot->id;
            if($automatic && $previous->editorial_day_id) $slot=app(\App\Services\FacebookEditorialCalendar::class)->apply($slot,\App\FacebookEditorialDay::findOrFail($previous->editorial_day_id));
            $settings=app(\App\Services\FacebookTemplateRotation::class)->settings($slot,$automatic?$previous:null);$settings->show_price=false;
            $history=$replacement->history($video,array_column($video->pieces,'id'));
            $snapshot=$replacement->replace(array_column($video->pieces,'id'),$data['product_ids'],$slot,$settings,$history['seen']);
            $attributes=['selection_slot_id'=>$slot->id,'replacement_group'=>$history['group']];
            if($automatic) {
                $attributes+=['publication_id'=>$previous->id,'scheduled_for'=>$video->scheduled_for,'context_hash'=>$video->context_hash];
                $video->update(['publication_id'=>null]);
            }
            $new=app(\App\Services\FacebookVideoFactory::class)->create($snapshot['items'],$settings,(int)$request->user()->id,$attributes);
            $replacement->remember($history['group'],array_column($new->pieces,'id'));
            if($automatic) {
                $items=$snapshot['items'];unset($snapshot['items']);
                $snapshot['caption']=app(\App\Services\FacebookVideoText::class)->caption($items,$settings->post_template);
                $previous->update($snapshot+['reason'=>'Regenerando el video con las piezas sustituidas.']);
                $previous->items()->delete();
                foreach($items as $item) $previous->items()->create(collect($item)->only(['product_id','product_name','caption','photo','fingerprint'])->all());
            }
            return $new;
        });
        return redirect()->route('facebook.videos.show',$new->id)->with('mensaje','Piezas sustituidas. Se generará una nueva versión del video sin precios.');
    }
    public function publish(int $id,Request $request,\App\Services\FacebookVideoPublisher $publisher) {
        $this->owned($id,$request);
        $data=$request->validate(['caption'=>'required|string|max:6000','confirmation'=>'required|in:PUBLICAR']);
        $publisher->queue($id,(int)$request->user()->id,$data['caption']);
        return redirect()->route('facebook.videos.show',$id)->with('mensaje','Video preparado para publicar como reel. El programador lo enviará en su siguiente ejecución.');
    }
    public function status(int $id,Request $request) {
        $v=$this->owned($id,$request); return response()->json(['status'=>$v->status,'error'=>$v->error,'publication_status'=>optional($v->publication)->status])->header('Cache-Control','private, no-store');
    }
    public function file(int $id,Request $request) {
        $v=$this->owned($id,$request); abort_unless($v->status==='ready',404);
        $poster=$request->boolean('poster'); $path=$v->directoryPath().($poster?'/poster.jpg':'/video.mp4'); abort_unless(is_file($path),404);
        if(!$poster && $request->boolean('download')) return response()->download($path,'catalogo-video-'.$v->id.'.mp4',['Cache-Control'=>'private, no-store']);
        return response()->file($path,['Content-Type'=>$poster?'image/jpeg':'video/mp4','Cache-Control'=>'private, no-store']);
    }
}
