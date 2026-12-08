<?php
namespace App\Console\Commands;
use App\{FacebookVideo,FacebookPublicationSetting};
use App\Services\FacebookVideoRenderer;
use Illuminate\Console\Command;
class FacebookVideos extends Command
{
    protected $signature='facebook:videos {--id= : Procesar un video pendiente específico}';
    protected $description='Genera un video pendiente del catálogo, sin publicar en Facebook';
    public function handle(FacebookVideoRenderer $renderer) {
        if(!FacebookPublicationSetting::whereKey(1)->value('enabled')) return 0;
        // Laravel 7 FileStore does not provide Cache::lock. Keep this local
        // process lock open for the entire render; the OS releases it on exit.
        $lock=fopen(storage_path('app/facebook-video-renderer.lock'),'c');
        if(!$lock) { $this->error('No se pudo abrir el bloqueo de videos. Revisa permisos de storage/app.'); return 1; }
        if(!flock($lock,LOCK_EX|LOCK_NB)) { fclose($lock); return 0; }
        try {
            FacebookVideo::where('status','rendering')->where('started_at','<',now()->subMinutes(20))->update(['status'=>'failed','error'=>'La generación se interrumpió. Crea un nuevo video.']);
            $query=FacebookVideo::where('status','pending')->orderByRaw('CASE WHEN publication_id IS NOT NULL THEN 0 ELSE 1 END')->orderBy('scheduled_for')->orderBy('id');
            if($this->option('id')) $query->whereKey($this->option('id'));
            $video=$query->first(); if(!$video) return 0;
            if(!FacebookPublicationSetting::whereKey(1)->value('enabled')) return 0;
            if(!FacebookVideo::whereKey($video->id)->where('status','pending')->update(['status'=>'rendering','started_at'=>now()])) return 0;
            try {
                $renderer->render($video); $path=$video->directoryPath().'/video.mp4';
                $video->update(['status'=>'ready','file_hash'=>is_file($path)?hash_file('sha256',$path):null,'error'=>null]); $this->info('Video '.$video->id.' listo. No se publicó nada.');
            } catch(\App\Services\FacebookVideoPaused $e) {
                $video->update(['status'=>'pending','started_at'=>null,'file_hash'=>null,'error'=>null]);
                return 0;
            } catch(\Throwable $e) {
                $message=$e instanceof \Symfony\Component\Process\Exception\ExceptionInterface ? 'No se pudo ejecutar FFmpeg. Revisa su instalación y los permisos del servidor.' : 'No fue posible generar el video. Comprueba disponibilidad, fotos y espacio en disco.';
                $video->update(['status'=>'failed','error'=>$message]); $this->error($message); return 1;
            }
            return 0;
        } finally { flock($lock,LOCK_UN); fclose($lock); }
    }
}
