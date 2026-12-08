<?php
namespace App\Services;
use App\{FacebookVideo,FacebookPublication,FacebookPublicationSetting,Producto,User};
use Illuminate\Support\{Str,Facades\DB};
use Illuminate\Validation\ValidationException;

class FacebookVideoPublisher
{
    public function canQueue(FacebookVideo $video): bool {
        if($video->status!=='ready') return false;
        $current=$video->publication;
        if($current && (in_array($current->status,['published','uncertain'],true) || ($current->status==='preparing' && $current->origin==='manual'))) return false;
        return !FacebookPublication::where('occurrence_key','like','manual-video:'.$video->id.':%')->whereIn('status',['published','uncertain','preparing'])->exists();
    }
    public function contentValid(FacebookVideo $video): bool {
        try {
            if($video->status!=='ready' || count($video->pieces)<3 || count($video->pieces)>6) return false;
            $path=$video->directoryPath().'/video.mp4';
            if(!$video->file_hash || !is_readable($path) || !hash_equals($video->file_hash,hash_file('sha256',$path))) return false;
            app(FacebookVideoRenderer::class)->sources($video);
            foreach($video->pieces as $piece) {
                $p=Producto::with('Materiales')->find($piece['id']);
                if(!$p || (string)$p->descripcion!==(string)$piece['name'] || (string)$p->codigo_barras!==(string)$piece['code']
                    || (string)optional($p->Materiales)->cNombreMaterial!==(string)$piece['material']) return false;
            }
            return true;
        } catch(\Throwable $e) { return false; }
    }
    public function caption(FacebookVideo $video): string {
        if($video->publication && trim((string)$video->publication->caption)!=='') return $video->publication->caption;
        $references=array_filter(array_column($video->pieces,'code'));
        return '✨ Descubre esta selección de '.config('app.name').'.'
            .($references?"\n\nReferencias: ".implode(', ',$references).'.':'')
            ."\n\n".app(FacebookConsultation::class)->invitation();
    }
    public function queue(int $id,int $userId,string $caption): FacebookPublication {
        return DB::transaction(function() use($id,$userId,$caption) {
            $settings=FacebookPublicationSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            $video=FacebookVideo::where('user_id',$userId)->whereKey($id)->lockForUpdate()->firstOrFail();
            if(!app(FacebookPhotoClient::class)->ready()) throw ValidationException::withMessages(['video'=>'Configura el envío real a Facebook antes de publicar el reel.']);
            if(!$this->canQueue($video)) throw ValidationException::withMessages(['video'=>'Este video ya se publicó o tiene un intento en curso. Revisa ese intento en el historial.']);
            $path=$video->directoryPath().'/video.mp4';
            // Compatibility with ready MP4s generated before file hashes were stored.
            if(!$video->file_hash && is_readable($path)) $video->update(['file_hash'=>hash_file('sha256',$path)]);
            if(!$this->contentValid($video)) throw ValidationException::withMessages(['video'=>'Cambió una pieza o su imagen, no tiene existencias o el MP4 ya no es válido. Genera otro video.']);
            $settings->show_price=false;$catalog=app(FacebookCatalog::class);$items=[];
            foreach($video->pieces as $piece) {
                $p=Producto::with(['Categorias','Materiales','imagenesAdicionales'])->findOrFail($piece['id']);
                $item=$catalog->snapshot($p,$settings);
                if(!$item) throw ValidationException::withMessages(['video'=>'Una pieza ya no está disponible para publicar.']);
                $items[]=$item;
            }
            $snapshot=$catalog->combine($items,$settings);
            if(!$snapshot) throw ValidationException::withMessages(['video'=>'No se pudo preparar la descripción del video.']);
            unset($snapshot['items']);
            $previous=$video->publication;
            $row=FacebookPublication::create(array_merge($snapshot,[
                'occurrence_key'=>'manual-video:'.$video->id.':'.Str::uuid(),'origin'=>'manual','user_id'=>$userId,
                'status'=>'preparing','destination'=>'reel','requested_destination'=>'reel','caption'=>$caption,
                'slot_id'=>optional($previous)->slot_id,'editorial_day_id'=>optional($previous)->editorial_day_id,
                'reason'=>'Reel solicitado manualmente. En espera del programador para enviarlo.',
                'expires_at'=>now()->addMinutes(30),'snapshot_template'=>$settings->template,'snapshot_post_template'=>$settings->post_template,
            ]));
            foreach($items as $item) $row->items()->create(collect($item)->only(['product_id','product_name','caption','photo','fingerprint'])->all());
            if($previous && $previous->status==='preparing') $previous->update(['status'=>'skipped','reason'=>'Sustituido por el envío manual del video.']);
            $video->update(['publication_id'=>$row->id,'scheduled_for'=>now()]);
            return $row;
        });
    }
    public function valid(FacebookVideo $video,FacebookPublication $row): bool {
        $user=User::find($row->user_id);
        return $user && $user->hasPermission('manage_facebook') && $user->hasPermission('publish_facebook')
            && $row->expires_at && $row->expires_at->isFuture() && $row->page_id===(string)config('facebook_publications.page_id')
            && app(FacebookPhotoClient::class)->ready() && $this->contentValid($video);
    }
}
