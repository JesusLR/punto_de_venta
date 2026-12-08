<?php
namespace App\Services;
use Illuminate\Support\Facades\Http;

class FacebookReelClient
{
    private function graph() { return 'https://graph.facebook.com/'.config('facebook_publications.version'); }
    private function request() {
        return Http::withToken(config('facebook_publications.page_token'))->acceptJson()
            ->withOptions(['connect_timeout'=>5,'timeout'=>30,'allow_redirects'=>false]);
    }
    private function failure($response): array {
        $code=data_get($response->json(),'error.code');
        if($response->status()>=400 && $response->status()<500 && is_numeric($code)) {
            return ['status'=>'failed','reason'=>'Meta rechazó el reel (HTTP '.$response->status().', código '.(int)$code.'). Revisa el token de página, CREATE_CONTENT y pages_manage_posts.'];
        }
        return ['status'=>'uncertain','reason'=>'Meta no confirmó el reel. Revisa Facebook; no se reintentará automáticamente.'];
    }
    public function publish(string $path,string $caption,callable $record,callable $valid): array {
        if(!app(FacebookPhotoClient::class)->ready() || !$valid()) return ['status'=>'skipped','reason'=>'Cambió la disponibilidad o la configuración del reel.'];
        if(!is_readable($path)) return ['status'=>'skipped','reason'=>'No se pudo leer el MP4.'];
        $stream=null;
        try {
            $base=$this->graph().'/'.config('facebook_publications.page_id').'/video_reels';
            $response=$this->request()->asForm()->post($base,['upload_phase'=>'start']);
            $id=data_get($response->json(),'video_id');
            if(!$response->successful() || data_get($response->json(),'error') || !is_scalar($id) || !preg_match('/^[0-9]{1,50}$/D',(string)$id)) return $this->failure($response);
            $id=(string)$id; $record($id,'uploading');
            // Construct the official upload URL. Never send the token to a response-provided host.
            $stream=fopen($path,'rb');
            $response=Http::withToken(config('facebook_publications.page_token'),'OAuth')->acceptJson()
                ->withOptions(['connect_timeout'=>5,'timeout'=>180,'allow_redirects'=>false])
                ->withHeaders(['offset'=>'0','file_size'=>(string)filesize($path),'Content-Type'=>'application/octet-stream'])
                // Laravel 7's withBody(resource) breaks its request-data middleware.
                // Supply the binary stream as a Guzzle option, without loading it in memory.
                ->withOptions(['body'=>$stream])
                ->send('POST','https://rupload.facebook.com/video-upload/'.config('facebook_publications.version').'/'.$id);
            fclose($stream); $stream=null;
            if(!$response->successful() || data_get($response->json(),'success')!==true) return $this->failure($response);
            if(!app(FacebookPhotoClient::class)->ready() || !$valid()) return ['status'=>'skipped','reason'=>'Cambió la pieza o configuración antes de publicar. El video cargado no se publicó.'];
            $record($id,'publishing');
            $response=$this->request()->asForm()->post($base,['upload_phase'=>'finish','video_id'=>$id,'video_state'=>'PUBLISHED','description'=>$caption]);
            if(!$response->successful() || data_get($response->json(),'success')!==true) return $this->failure($response);
            $record($id,'processing');
            return ['status'=>'uncertain','reason'=>'Meta aceptó el reel y está procesándolo. Se consultará su estado sin reenviarlo.'];
        } catch(\Throwable $e) {
            return ['status'=>'uncertain','reason'=>'No se confirmó el resultado del reel. Revisa Facebook; no se reintentará automáticamente.'];
        } finally { if(is_resource($stream)) fclose($stream); }
    }
    public function status(string $id): ?array {
        if(!preg_match('/^[0-9]{1,50}$/D',$id)) return null;
        try {
            $r=$this->request()->get($this->graph().'/'.$id,['fields'=>'status']);
            if(!$r->successful() || data_get($r->json(),'error')) return null;
            $status=data_get($r->json(),'status'); if(!is_array($status)) return null;
            // A ready video is not evidence of publication. Require the publishing phase.
            if(in_array($status['publishing_phase']['status'] ?? '',['complete','completed'],true) && ($status['publishing_phase']['publish_status'] ?? '')==='published') {
                $result=['status'=>'published','reason'=>null];
                $time=$status['publishing_phase']['publish_time'] ?? null;
                if(is_string($time) && preg_match('/^\d{4}-\d{2}-\d{2}T/',$time)) {
                    try { $result['published_at']=\Carbon\Carbon::parse($time)->setTimezone(config('app.timezone')); } catch(\Throwable $e) {}
                } elseif(is_numeric($time) && (int)$time>0) {
                    $result['published_at']=\Carbon\Carbon::createFromTimestamp((int)$time)->setTimezone(config('app.timezone'));
                }
                return $result;
            }
            if(in_array($status['video_status'] ?? '',['error','expired','upload_failed'],true) || ($status['publishing_phase']['status'] ?? '')==='error')
                return ['status'=>'uncertain','reason'=>'Meta reportó un problema al procesar el reel. Revisa la página antes de resolver el historial.'];
        } catch(\Throwable $e) { /* Only fixed text is persisted; no tokens or raw response. */ }
        return null;
    }
}
