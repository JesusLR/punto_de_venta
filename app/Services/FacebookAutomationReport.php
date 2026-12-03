<?php
namespace App\Services;

use App\FacebookPublication;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class FacebookAutomationReport
{
    public function summary(Carbon $start, Carbon $end): array
    {
        $rows = FacebookPublication::where('created_at','>=',$start)->where('created_at','<',$end)
            ->whereNotIn('status',['draft'])->get();
        $published = FacebookPublication::where('status','published')->where('published_at','>=',$start)
            ->where('published_at','<',$end)->with('items')->get();
        $products=[];
        foreach ($published as $row) {
            $items=$row->items->isNotEmpty() ? $row->items : collect([$row]);
            foreach ($items as $item) {
                if (!$item->product_id) continue;
                $id=$item->product_id;
                if (!isset($products[$id])) $products[$id]=['name'=>$item->product_name ?: 'Producto #'.$id,'count'=>0];
                $products[$id]['count']++;
            }
        }
        usort($products,function ($a,$b) { return $b['count'] <=> $a['count']; });
        return ['start'=>$start->copy()->timezone('America/Mexico_City')->toDateString(),
            'end'=>$end->copy()->subSecond()->timezone('America/Mexico_City')->toDateString(),
            'published'=>$published->count(),'failed'=>$rows->where('status','failed')->count(),
            'skipped'=>$rows->where('status','skipped')->count(),'uncertain'=>$rows->where('status','uncertain')->count(),
            'simulated'=>$rows->where('status','simulated')->count(),'products'=>array_slice($products,0,10)];
    }

    public function alerts(): array
    {
        $alerts=[];
        $uncertain=FacebookPublication::where('status','uncertain')->count();
        if ($uncertain) $alerts[]=$uncertain.' envío(s) incierto(s): revisa Facebook y resuelve el historial. Los envíos reales están bloqueados.';
        $failed=FacebookPublication::where('status','failed')->where('created_at','>=',now()->subDay())->count();
        if ($failed) $alerts[]=$failed.' publicación(es) rechazada(s) en las últimas 24 horas. Revisa el motivo en el historial.';
        $skipped=FacebookPublication::where('origin','scheduled')->where('status','skipped')->where('created_at','>=',now()->subDay())->count();
        if ($skipped >= 3) $alerts[]=$skipped.' omisiones automáticas en las últimas 24 horas. Revisa disponibilidad y configuración.';
        $health=DB::table('facebook_automation_reports')->where('report_key','health')->first();
        if (!$health) $alerts[]='La comprobación diaria de conexión todavía no se ha ejecutado.';
        else {
            $data=json_decode($health->payload,true);
            if (empty($data['ok'])) $alerts[]=$data['message'] ?? 'Revisa la conexión con Meta.';
            if (Carbon::parse($health->updated_at)->lt(now()->subHours(26))) $alerts[]='La comprobación de conexión lleva más de 26 horas sin actualizarse. Revisa el cron.';
        }
        return $alerts;
    }

    public function save(string $key, array $payload): void
    {
        DB::table('facebook_automation_reports')->updateOrInsert(['report_key'=>$key],
            ['payload'=>json_encode($payload),'created_at'=>now(),'updated_at'=>now()]);
    }

    public function notifications(): array
    {
        $notifications=[];
        foreach ($this->alerts() as $alert) {
            $notifications[]=['id'=>crc32(now()->timezone('America/Mexico_City')->toDateString().$alert) & 0x7fffffff,
                'type'=>'facebook_alert','icon'=>'fas fa-exclamation-triangle','title'=>'Facebook necesita atención',
                'description'=>e($alert),'time_ago'=>'Revisión automática','url'=>route('facebook.index').'#fb-automation'];
        }
        $week=DB::table('facebook_automation_reports')->where('report_key','like','week:%')->where('created_at','>=',now()->subWeek())->orderBy('report_key','desc')->first();
        if ($week) $notifications[]=['id'=>$week->id,'type'=>'facebook_weekly','icon'=>'fab fa-facebook',
            'title'=>'Resumen semanal de Facebook disponible','description'=>'Consulta los resultados y las piezas más mostradas.',
            'time_ago'=>'Semana anterior','url'=>route('facebook.index').'#fb-automation'];
        return $notifications;
    }
}
