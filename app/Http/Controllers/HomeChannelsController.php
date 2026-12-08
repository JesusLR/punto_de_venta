<?php
namespace App\Http\Controllers;
use App\{FacebookPublication,FacebookPublicationSetting,FacebookPublicationSlot,HomepageSetting};
use App\Services\OpenWaService;
use Illuminate\Support\Facades\Cache;

class HomeChannelsController extends Controller
{
    public function __construct() {
        $this->middleware('auth');
        $this->middleware('permission:manage_whatsapp')->only('whatsapp');
        $this->middleware('permission:manage_facebook')->only('facebook');
    }
    public function whatsapp(OpenWaService $openwa) {
        $key='home-whatsapp:'.hash('sha256',json_encode([config('services.openwa.url'),config('services.openwa.system_key'),
            config('services.openwa.source_system'),config('services.openwa.session_id'),HomepageSetting::getValue('wa_session_id')]));
        $data=Cache::remember($key,15,function() use($openwa) {
            try {
                $sessions=$openwa->getSessions(5)->json()['sessions'];
                $id=$openwa->getActiveSessionId($sessions); $selected=null; $connected=0;
                foreach($sessions as $session) {
                    if(strtolower($session['status'] ?? '')==='ready' && !empty($session['engineLoaded'])) $connected++;
                    if($session['id']===$id) $selected=$session;
                }
                $ready=$selected && strtolower($selected['status'] ?? '')==='ready' && !empty($selected['engineLoaded']);
                $name=(string)($selected['name'] ?? '');
                $prefix=str_replace('_','-',config('services.openwa.source_system')).'--';
                if(strpos($name,$prefix)===0) $name=substr($name,strlen($prefix));
                return ['state'=>$ready?'connected':($connected?'other':'disconnected'),
                    'label'=>$ready?'Conectada':($connected?'Otra sesión conectada':'Sin sesión conectada'),
                    'detail'=>$ready?'La sesión para envíos está disponible.':($connected?'La sesión seleccionada para envíos no está conectada.':'Vincula una sesión desde Inicio de sesión.'),
                    'session'=>mb_substr($name,0,80),'connected'=>$connected,'checked_at'=>now()->timezone('America/Mexico_City')->format('H:i')];
            } catch(\Throwable $e) {
                return ['state'=>'unknown','label'=>'No disponible','detail'=>'No se pudo consultar el estado de WhatsApp.','session'=>'','connected'=>null,
                    'checked_at'=>now()->timezone('America/Mexico_City')->format('H:i')];
            }
        });
        return response()->json($data)->header('Cache-Control','private, no-store');
    }
    public function facebook() {
        $settings=FacebookPublicationSetting::find(1);
        $start=now()->timezone('America/Mexico_City')->startOfDay()->setTimezone(config('app.timezone'));
        $end=$start->copy()->addDay();
        $totals=FacebookPublication::where('status','published')->where('published_at','>=',$start)->where('published_at','<',$end)
            ->selectRaw('destination, COUNT(*) as total')->groupBy('destination')->pluck('total','destination');
        $last=FacebookPublication::where('status','!=','draft')->latest('id')->first();
        return response()->json(['enabled'=>(bool)optional($settings)->enabled,
            'active_slots'=>FacebookPublicationSlot::where('enabled',true)->count(),
            'today'=>['posts'=>(int)($totals['feed'] ?? 0)+(int)($totals[''] ?? 0),'stories'=>(int)($totals['story'] ?? 0),'reels'=>(int)($totals['reel'] ?? 0)],
            'last'=>$last?['format'=>$last->destinationLabel(),'status'=>FacebookPublication::LABELS[$last->status] ?? 'Registrada',
                'date'=>($last->published_at ?: $last->created_at)->timezone('America/Mexico_City')->format('d/m H:i')]:null,
            'checked_at'=>now()->timezone('America/Mexico_City')->format('H:i')])->header('Cache-Control','private, no-store');
    }
}
