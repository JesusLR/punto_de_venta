<?php
namespace App\Http\Controllers;

use App\{FacebookEditorialPlan,FacebookEditorialDay,FacebookPublicationSetting,FacebookPublicationSlot,FacebookMessageTemplate,FacebookPublication};
use App\Services\{FacebookEditorialCalendar,FacebookPhotoClient,FacebookPublisher};
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FacebookEditorialController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth','permission:manage_facebook']);
    }
    public function index(Request $request)
    {
        $request->validate(['plan'=>'nullable|integer|exists:facebook_editorial_plans,id']);
        $plans=FacebookEditorialPlan::orderBy('id','desc')->get();
        $plan=$request->filled('plan') ? $plans->firstWhere('id',(int)$request->plan) : $plans->first();
        if($plan) $plan->load(['slot','days.publications']);
        return view('facebook.calendar',['plans'=>$plans,'plan'=>$plan,'slots'=>FacebookPublicationSlot::orderBy('id')->get(),
            'templates'=>FacebookMessageTemplate::orderBy('name')->get(),'today'=>Carbon::now('America/Mexico_City')->toDateString()]);
    }
    public function store(Request $request,FacebookEditorialCalendar $calendar)
    {
        $data=$request->validate(['slot_id'=>'required|integer|exists:facebook_publication_slots,id','start_date'=>'required|date_format:Y-m-d']);
        if($data['start_date']<Carbon::now('America/Mexico_City')->toDateString()) throw ValidationException::withMessages(['start_date'=>'Elige hoy o una fecha futura en Ciudad de México.']);
        $plan=$calendar->create(FacebookPublicationSlot::findOrFail($data['slot_id']),Carbon::createFromFormat('Y-m-d',$data['start_date'],'America/Mexico_City')->startOfDay());
        return redirect()->route('facebook.calendar',['plan'=>$plan->id])->with('mensaje','Calendario de 28 días creado en pausa. Revisa las plantillas y genera una vista previa antes de activarlo.');
    }
    public function state(int $id,Request $request,FacebookPhotoClient $client)
    {
        $data=$request->validate(['enabled'=>'required|boolean']);
        if($data['enabled']) abort_unless($request->user()->hasPermission('publish_facebook'),403);
        DB::transaction(function() use($id,$data,$client) {
            FacebookPublicationSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            $plan=FacebookEditorialPlan::findOrFail($id);
            if($data['enabled']) {
                if(!$client->ready() || !FacebookPublication::hasFirstManual()) throw ValidationException::withMessages(['enabled'=>'Configura el envío real y confirma la primera publicación manual antes de activar.']);
                if($plan->end_date->toDateString()<Carbon::now('America/Mexico_City')->toDateString()) throw ValidationException::withMessages(['enabled'=>'Este calendario ya terminó. Crea uno nuevo.']);
                $overlap=FacebookEditorialPlan::where('id','!=',$id)->where('slot_id',$plan->slot_id)->where('enabled',true)
                    ->whereDate('start_date','<=',$plan->end_date->toDateString())->whereDate('end_date','>=',$plan->start_date->toDateString())->exists();
                if($overlap) throw ValidationException::withMessages(['enabled'=>'Ya hay un calendario activo para ese horario y periodo. Paúsalo antes de activar este.']);
            }
            $plan->update(['enabled'=>$data['enabled']]);
        });
        return back()->with('mensaje',$data['enabled']?'Calendario activado. También deben estar activos la automatización general y el horario.':'Calendario pausado. El horario vuelve a utilizar su programación habitual.');
    }
    public function updateDay(int $id,Request $request)
    {
        $data=$request->validate(['notes'=>'nullable|string|max:1500','message_template_id'=>'nullable|integer|exists:facebook_message_templates,id','completed'=>'nullable|boolean']);
        $day=FacebookEditorialDay::findOrFail($id);
        $attributes=['notes'=>$data['notes'] ?? ''];
        if($day->mode==='auto') $attributes['message_template_id']=$data['message_template_id'] ?? null;
        else {$attributes['completed_at']=!empty($data['completed'])?now():null;$attributes['completed_by']=!empty($data['completed'])?$request->user()->id:null;}
        $day->update($attributes);return back()->with('mensaje','Día actualizado.');
    }
    public function videos(int $id,Request $request)
    {
        $data=$request->validate(['automatic_videos'=>'required|boolean','video_count'=>'required|integer|min:3|max:6']);
        abort_unless($request->user()->hasPermission('publish_facebook'),403);
        DB::transaction(function() use($id,$data,$request) {
            FacebookPublicationSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            $plan=FacebookEditorialPlan::with('slot')->findOrFail($id);
            $plan->update(['automatic_videos'=>$data['automatic_videos'],'video_count'=>$data['video_count'],'video_user_id'=>$request->user()->id]);
            foreach($plan->days()->whereDate('date','>=',Carbon::now('America/Mexico_City')->toDateString())->get() as $day) {
                if($day->date->dayOfWeekIso!==2) continue;
                $day->update(['mode'=>$data['automatic_videos']?'auto':'manual','destination'=>$data['automatic_videos']?'reel':'feed',
                    'rule'=>$data['automatic_videos']?($plan->slot->rule ?: 'newest'):null,
                    'title'=>$data['automatic_videos']?'Reel automático del catálogo':'Video corto de una pieza']);
            }
        });
        return back()->with('mensaje',$data['automatic_videos']?'Videos automáticos configurados para los martes. Se enviarán si el calendario, el horario y la automatización general están activos.':'Videos de los martes en preparación manual.');
    }
    public function format(int $id,Request $request) {
        abort_unless($request->user()->hasPermission('publish_facebook'),403);
        $data=$request->validate(['destination'=>'required|in:feed,reel']);
        DB::transaction(function() use($id,$data,$request) {
            FacebookPublicationSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            $day=FacebookEditorialDay::with('plan.slot')->findOrFail($id);
            if($day->mode==='auto' && $day->destination===$data['destination']) return;
            $due=Carbon::parse($day->date->toDateString().' '.$day->plan->slot->time,'America/Mexico_City');
            if($due->lte(Carbon::now('America/Mexico_City'))) throw ValidationException::withMessages(['destination'=>'El horario de este día ya pasó. Cambia el formato de un día futuro.']);
            app(FacebookEditorialCalendar::class)->invalidatePending($day);
            $attributes=['mode'=>'auto','destination'=>$data['destination'],
                'rule'=>($day->destination==='reel' || !$day->rule)?$day->plan->slot->rule:$day->rule,
                'video_user_id'=>$data['destination']==='reel'?$request->user()->id:null,
                'completed_at'=>null,'completed_by'=>null];
            if(in_array($day->title,['Video corto de una pieza','Reel automático del catálogo','Reel del catálogo','Publicación del catálogo'],true))
                $attributes['title']=$data['destination']==='reel'?'Reel del catálogo':'Publicación del catálogo';
            $day->update($attributes);
        });
        return back()->with('mensaje','Formato actualizado: '.($data['destination']==='reel'?'reel.':'publicación con imágenes.'));
    }
    public function preview(int $id,Request $request,FacebookEditorialCalendar $calendar,FacebookPublisher $publisher)
    {
        $day=FacebookEditorialDay::with('plan.slot')->findOrFail($id);
        abort_unless($day->mode==='auto' && $day->plan && $day->plan->slot,422,'Este día requiere preparar y publicar contenido manualmente.');
        if($day->destination==='reel') {
            if(!FacebookPublicationSetting::whereKey(1)->value('enabled')) throw ValidationException::withMessages(['video'=>'Activa la publicación automática antes de generar un video.']);
            $slot=$calendar->apply($day->plan->slot,$day);
            $settings=app(\App\Services\FacebookTemplateRotation::class)->settings($slot);
            $settings->show_price=false;
            $snapshot=app(\App\Services\FacebookCatalog::class)->select($slot,$settings);
            if(!$snapshot || count($snapshot['items'])!==$slot->product_count) throw ValidationException::withMessages(['preview'=>'No hay suficientes piezas elegibles para generar el video.']);
            $video=app(\App\Services\FacebookVideoFactory::class)->create($snapshot['items'],$settings,(int)$request->user()->id,['selection_slot_id'=>$slot->id]);
            return redirect()->route('facebook.videos.show',$video->id);
        }
        $row=$publisher->preview($calendar->apply($day->plan->slot,$day),(int)$request->user()->id);
        return redirect()->route('facebook.preview.show',$row->id);
    }
}
