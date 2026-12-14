<?php
namespace App\Services;

use App\{FacebookEditorialPlan,FacebookEditorialDay,FacebookMessageTemplate,FacebookPublicationSetting,FacebookPublicationSlot};
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class FacebookEditorialCalendar
{
    public const DAYS=[
        1=>['Novedades del catálogo','auto','newest','feed'],
        2=>['Video corto de una pieza','manual',null,'feed'],
        3=>['Selección para regalo','auto','varied','feed'],
        4=>['Consejo de cuidado o materiales','manual',null,'feed'],
        5=>['Favoritos y más vendidos','auto','smart','feed'],
        6=>['Empaque, reparación o experiencia','manual',null,'feed'],
        7=>['Historias y atención del negocio','auto','varied','story'],
    ];

    public function create(FacebookPublicationSlot $slot, Carbon $start): FacebookEditorialPlan
    {
        return DB::transaction(function () use($slot,$start) {
            FacebookPublicationSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            $plan=FacebookEditorialPlan::create(['slot_id'=>$slot->id,'name'=>'Calendario de prueba · 4 semanas',
                'start_date'=>$start->toDateString(),'end_date'=>$start->copy()->addDays(27)->toDateString(),'enabled'=>false]);
            $settings=FacebookPublicationSetting::findOrFail(1);
            $angles=['Descubre una pieza para acompañarte cada día.','Encuentra un detalle para celebrar a alguien especial.',
                'Explora estilos y elige la pieza que más va contigo.','Una selección para regalar o consentirte.'];
            for($i=0;$i<28;$i++) {
                $date=$start->copy()->addDays($i);$type=self::DAYS[$date->dayOfWeekIso];$week=(int)floor($i/7);
                $templateId=null;
                if($type[1]==='auto') {
                    $intro=[1=>'✨ Conoce las piezas agregadas más recientemente a nuestro catálogo.',3=>'🎁 Hay detalles que hacen especial cualquier ocasión.',
                        5=>'💎 Una selección de novedades, favoritos y piezas de nuestro catálogo.',7=>'✨ Mira las piezas disponibles de nuestra selección de hoy.'][$date->dayOfWeekIso];
                    $template=FacebookMessageTemplate::create(['name'=>'Calendario '.$plan->id.' · '.$date->format('d/m').' · '.$type[0],
                        'occasion'=>'Calendario de 4 semanas','post_template'=>$intro."\n\n".$angles[$week]."\n\nDescubre más en {catalogo}",
                        'template'=>$settings->template]);$templateId=$template->id;
                }
                $notes=[2=>'Graba un video original mostrando una pieza puesta, su tamaño y sus detalles. Publica manualmente cuando esté listo.',
                    4=>'Prepara un consejo verificable sobre cuidado o materiales. Revisa que aplique a las piezas mostradas antes de publicar.',
                    6=>'Prepara una foto o video real del empaque o reparación. Para experiencias de clientes, solicita autorización. Publica manualmente.'];
                FacebookEditorialDay::create(['plan_id'=>$plan->id,'date'=>$date->toDateString(),'title'=>$type[0],
                    'mode'=>$type[1],'rule'=>$type[2],'destination'=>$type[3],'message_template_id'=>$templateId,
                    'notes'=>$notes[$date->dayOfWeekIso] ?? 'Selección automática con existencias e imagen válida. Conserva los filtros y la cantidad del horario elegido.']);
            }
            return $plan;
        });
    }

    public function scheduledSlot(FacebookPublicationSlot $slot, Carbon $date): FacebookPublicationSlot
    {
        $day=FacebookEditorialDay::whereDate('date',$date->toDateString())->whereHas('plan',function($q) use($slot) {$q->where('enabled',true)->where('slot_id',$slot->id);})->with('plan')->first();
        if (!$day) return $slot;
        if ($day->mode!=='auto') {$slot=clone $slot;$slot->enabled=false;return $slot;}
        return $this->apply($slot,$day);
    }

    public function apply(FacebookPublicationSlot $slot, FacebookEditorialDay $day): FacebookPublicationSlot
    {
        $copy=clone $slot;$copy->rule=$day->rule ?: $slot->rule;$copy->destination=$day->destination;
        $copy->editorial_day_id=$day->id;
        // Resolve old single-category slots before overriding their selection rule.
        $copy->category_ids=$slot->categoryIds();
        if($day->destination==='reel') {
            $copy->rule=$slot->rule;
            $copy->product_count=max(3,min(6,(int)$day->plan->video_count));
            if($copy->rule==='manual') $copy->product_ids=array_slice($copy->productIds(),0,$copy->product_count);
        }
        return $copy;
    }

    public function invalidatePending(FacebookEditorialDay $day): void {
        $slot=$day->plan->slot;if(!$slot) return;
        $prefix='scheduled:'.$slot->id.':'.$day->date->toDateString().':';
        $rows=\App\FacebookPublication::where('editorial_day_id',$day->id)->where('origin','scheduled')->where('status','preparing')->whereNull('attempted_at')->lockForUpdate()->get();
        foreach($rows as $row) {
            $row->update(['occurrence_key'=>'changed:'.$row->id.':'.\Illuminate\Support\Str::uuid(),'status'=>'skipped','reason'=>'La programación de este día fue modificada antes del envío.']);
            \App\FacebookVideo::where('publication_id',$row->id)->where('status','pending')->update(['status'=>'failed','error'=>'El día del calendario cambió. Se preparará otro video con la nueva configuración.']);
        }
        DB::table('facebook_selection_overrides')->where('occurrence_key','like',$prefix.'%')->delete();
    }

    public function settings(FacebookPublicationSlot $slot, FacebookPublicationSetting $settings): FacebookPublicationSetting
    {
        if (!$slot->editorial_day_id) return $settings;
        $day=FacebookEditorialDay::findOrFail($slot->editorial_day_id);
        $template=$day->message_template_id ? FacebookMessageTemplate::find($day->message_template_id) : null;
        if($template) {$settings->template=$template->template;$settings->post_template=$template->post_template;$settings->selected_template_id=$template->id;}
        return $settings;
    }
}
