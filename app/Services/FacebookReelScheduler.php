<?php
namespace App\Services;
use App\{FacebookEditorialDay,FacebookPublication,FacebookPublicationSetting,FacebookVideo,HomepageSetting,Producto,User};
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class FacebookReelScheduler
{
    private function reason(): ?string {
        if(!FacebookPublicationSetting::findOrFail(1)->enabled || !app(FacebookPhotoClient::class)->ready()) return 'Publicación automática pausada o envío real sin configurar.';
        if(!FacebookPublication::hasFirstManual()) return 'Falta la primera publicación manual confirmada para esta página.';
        return null;
    }
    private function daySlot(FacebookEditorialDay $day) {
        $plan=$day->plan; $slot=$plan ? $plan->slot : null;
        if(!$slot || !$plan->enabled || (!$plan->automatic_videos && !$day->video_user_id) || !$slot->enabled || $day->mode!=='auto' || $day->destination!=='reel') return null;
        $user=User::find($day->video_user_id ?: $plan->video_user_id);
        if(!$user || !$user->hasPermission('manage_facebook') || !$user->hasPermission('publish_facebook')) return null;
        $copy=app(FacebookEditorialCalendar::class)->apply($slot,$day);
        $copy->product_count=max(3,min(6,(int)$plan->video_count));
        if($copy->rule==='manual') $copy->product_ids=array_slice($copy->productIds(),0,$copy->product_count);
        return $copy;
    }
    private function context($slot,$settings): string {
        return hash('sha256',json_encode([$slot->id,$slot->time,$slot->rule,$slot->categoryIds(),$slot->materialIds(),$slot->productIds(),$slot->product_count,
            $settings->show_price,$settings->template,$settings->post_template,config('facebook_publications.page_id'),config('facebook_publications.version'),
            config('app.name'),HomepageSetting::getValue('contact_phone',''),HomepageSetting::getValue('wa_typebot_trigger','JOYERIA')]));
    }
    public function prepare(): int {
        if(!FacebookPublicationSetting::whereKey(1)->value('enabled')) return 0;
        $local=Carbon::now('America/Mexico_City'); $count=0;
        // Include tomorrow to support slots just after midnight. Never replay missed occurrences.
        $days=FacebookEditorialDay::with('plan.slot')->whereDate('date','>=',$local->toDateString())->whereDate('date','<=',$local->copy()->addDay()->toDateString())
            ->where('mode','auto')->where('destination','reel')->get();
        foreach($days as $day) {
            $slot=$this->daySlot($day); if(!$slot) continue;
            $due=Carbon::parse($day->date->toDateString().' '.$slot->time,'America/Mexico_City');
            if($due->lt($local->copy()->startOfMinute()) || $due->gt($local->copy()->addMinutes(10))) continue;
            $key='scheduled:'.$slot->id.':'.$day->date->toDateString().':'.$slot->time;
            $created=DB::transaction(function() use($day,$slot,$due,$key) {
                $global=FacebookPublicationSetting::whereKey(1)->lockForUpdate()->firstOrFail();
                if(!$global->enabled) return false;
                if(FacebookPublication::where('occurrence_key',$key)->exists()) return false;
                $reason=$this->reason();
                $settings=app(FacebookTemplateRotation::class)->settings($slot);
                $settings->show_price=false;
                $snapshot=$reason ? null : app(FacebookCatalog::class)->select($slot,$settings);
                if($snapshot && count($snapshot['items'])!==$slot->product_count) {$snapshot=null;$reason='No hay suficientes piezas con existencias y foto válida para generar el reel.';}
                if(!$snapshot && $due->gt(Carbon::now('America/Mexico_City'))) return false;
                $items=$snapshot['items'] ?? []; unset($snapshot['items']);
                if($snapshot) $snapshot['caption']=app(FacebookVideoText::class)->caption($items,$settings->post_template);
                $row=FacebookPublication::create(array_merge($snapshot ?: [],[
                    'occurrence_key'=>$key,'slot_id'=>$slot->id,'editorial_day_id'=>$day->id,'user_id'=>$day->video_user_id ?: $day->plan->video_user_id,
                    'origin'=>'scheduled','status'=>$snapshot?'preparing':'skipped','destination'=>'reel','requested_destination'=>'reel',
                    'page_id'=>(string)config('facebook_publications.page_id'),'reason'=>$snapshot?'Generando el video antes del horario.':($reason ?: 'No hay piezas elegibles para el reel.'),
                    'snapshot_template'=>$settings->template,'snapshot_post_template'=>$settings->post_template,
                ]));
                foreach($items as $item) $row->items()->create(collect($item)->only(['product_id','product_name','caption','photo','fingerprint'])->all());
                if(!$snapshot) return true;
                try {
                    app(FacebookVideoFactory::class)->create($items,$settings,(int)($day->video_user_id ?: $day->plan->video_user_id),[
                        'publication_id'=>$row->id,'selection_slot_id'=>$slot->id,'scheduled_for'=>$due->copy()->setTimezone(config('app.timezone')),'context_hash'=>$this->context($slot,$settings)]);
                } catch(\Throwable $e) { $row->update(['status'=>'skipped','reason'=>'Cambió una pieza al preparar el reel. Sin envío ni reintento automático.']); }
                return true;
            });
            if($created) $count++;
        }
        return $count;
    }
    private function valid(FacebookVideo $video,FacebookPublication $row): bool {
        if($row->origin==='manual') return app(FacebookVideoPublisher::class)->valid($video,$row);
        try {
            $day=FacebookEditorialDay::with('plan.slot')->find($row->editorial_day_id);
            $slot=$day ? $this->daySlot($day) : null;
            if(!$slot || $row->page_id!==(string)config('facebook_publications.page_id')) return false;
            if(!FacebookPublicationSetting::findOrFail(1)->enabled || !app(FacebookPhotoClient::class)->ready() || !FacebookPublication::hasFirstManual()) return false;
            if(now()->gt($video->scheduled_for->copy()->addMinutes(15))) return false;
            $settings=app(FacebookTemplateRotation::class)->settings($slot);
            $settings->show_price=false;
            if(!hash_equals($video->context_hash,$this->context($slot,$settings))) return false;
            $catalog=app(FacebookCatalog::class);
            foreach($row->items as $item) {
                $p=Producto::with(['Categorias','Materiales','imagenesAdicionales'])->find($item->product_id);
                $snapshot=$p ? $catalog->snapshot($p,$settings) : null;
                if(!$p || !$snapshot || !$catalog->matchesRule($p,$slot,$settings) || !hash_equals($item->fingerprint,$snapshot['fingerprint'])) return false;
            }
            app(FacebookVideoRenderer::class)->sources($video);
            $path=$video->directoryPath().'/video.mp4';
            return $video->status==='ready' && $video->file_hash && is_readable($path) && hash_equals($video->file_hash,hash_file('sha256',$path));
        } catch(\Throwable $e) { return false; }
    }
    public function dispatch(bool $simulate=false): int {
        $count=0;
        $videos=FacebookVideo::whereNotNull('publication_id')->where('scheduled_for','<=',now())->whereHas('publication',function($q){$q->where('status','preparing');})->get();
        foreach($videos as $video) {
            if(in_array($video->status,['pending','rendering'],true) && now()->lte($video->scheduled_for->copy()->addMinutes(15))) continue;
            $id=DB::transaction(function() use($video) {
                FacebookPublicationSetting::whereKey(1)->lockForUpdate()->firstOrFail();
                $row=FacebookPublication::whereKey($video->publication_id)->lockForUpdate()->firstOrFail();
                if($row->status!=='preparing') return null;
                if(!$this->valid($video,$row)) {
                    $row->update(['status'=>'skipped','reason'=>$video->status==='failed'?'No se pudo generar el video. Revisa FFmpeg y los permisos del servidor.':'Cambió una pieza, la configuración o venció el plazo del reel. No se publicó.']); return null;
                }
                if(FacebookPublication::where('destination','reel')->where('attempted_at','>=',now()->subDay())->count()>=30) {
                    $row->update(['status'=>'skipped','reason'=>'Se alcanzó el límite local de 30 intentos de reels en 24 horas.']); return null;
                }
                $row->update(['status'=>'uncertain','attempted_at'=>now(),'reel_stage'=>'starting','reason'=>'Envío del reel reservado. No reintentar.']); return $row->id;
            });
            if(!$id) continue;
            $row=FacebookPublication::with('items')->findOrFail($id);
            if($simulate) $result=['status'=>'simulated','reason'=>'Simulación del reel exitosa. No se contactó a Meta.'];
            else $result=app(FacebookReelClient::class)->publish($video->directoryPath().'/video.mp4',$row->caption,
                function($facebookId,$stage) use($row) {$row->update(['facebook_id'=>$facebookId,'reel_stage'=>$stage]);},
                function() use($row,$video) {return $this->valid($video,$row);});
            $row->update($result); $count++;
        }
        return $count;
    }
    public function reconcile(): void {
        // GET only: never repeat a start, upload or finish, even after a crash.
        $rows=FacebookPublication::where('destination','reel')->where('status','uncertain')->whereIn('reel_stage',['publishing','processing'])
            ->where('page_id',(string)config('facebook_publications.page_id'))->whereNotNull('facebook_id')
            ->orderBy('updated_at')->orderBy('id')->limit(20)->get();
        foreach($rows as $row) {
            if($row->page_id!==(string)config('facebook_publications.page_id')) continue;
            $result=app(FacebookReelClient::class)->status($row->facebook_id);
            if(!$result) {
                // Rotate bounded read-only checks, including records older than twenty minutes.
                FacebookPublication::whereKey($row->id)->where('status','uncertain')->update(['updated_at'=>now()]);
                continue;
            }
            if($result['status']==='published') $result['published_at']=$result['published_at'] ?? now();
            DB::transaction(function() use($row,$result) {
                $current=FacebookPublication::whereKey($row->id)->lockForUpdate()->firstOrFail();
                if($current->status!=='uncertain') return;
                $current->update($result);
                if($result['status']==='published') FacebookEditorialDay::whereKey($row->editorial_day_id)->update(['completed_at'=>now()]);
            });
        }
    }
}
