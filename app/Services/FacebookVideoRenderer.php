<?php
namespace App\Services;
use App\{FacebookVideo,Producto,FacebookPublicationSetting};
use Symfony\Component\Process\Process;

class FacebookVideoRenderer
{
    private function ensureEnabled(): void {
        if(!FacebookPublicationSetting::whereKey(1)->value('enabled')) throw new FacebookVideoPaused;
    }
    public function binary(): string {
        $binary=config('facebook_videos.binary','ffmpeg');
        if(PHP_OS_FAMILY==='Windows' && $binary==='ffmpeg') {
            $found=glob(storage_path('app/ffmpeg/*/bin/ffmpeg.exe'));
            if($found) return $found[0];
        }
        return $binary;
    }
    public function sources(FacebookVideo $video): array {
        $sources=[];
        foreach($video->pieces as $piece) {
            $p=Producto::with(['imagenesAdicionales'])->find($piece['id']);
            $photo=$p ? app(FacebookCatalog::class)->photo($p) : null;
            if(!$p || !$p->lActivo || $p->existencia<=0 || !$photo || !hash_equals($piece['hash'],$photo['hash']) || $piece['photo']!==$photo['name'])
                throw new \RuntimeException('Una pieza dejó de estar disponible o cambió su foto. Genera otro video.');
            $sources[]=$photo['path'];
        }
        return $sources;
    }
    public function render(FacebookVideo $video): void {
        $this->ensureEnabled();
        $directory=$video->directoryPath();
        if(!is_dir($directory) && !mkdir($directory,0775,true) && !is_dir($directory)) throw new \RuntimeException('No se pudo crear el directorio del video.');
        $slides=[]; $process=null;
        try {
            $sources=$this->sources($video);
            foreach($video->pieces as $i=>$piece) {
                $this->ensureEnabled();
                $asset=app(FacebookStoryImage::class)->create($sources[$i],$piece['name'],'',$piece['material'],$piece['code']);
                $source=storage_path('app/facebook-stories/'.$asset['story_asset']);
                $path=$directory.'/slide-'.$i.'.jpg';
                if(!rename($source,$path)) { @unlink($source); throw new \RuntimeException('No se pudo preparar la foto.'); }
                $slides[]=$path;
            }
            copy($slides[0],$directory.'/poster.jpg');
            $slides[]=$this->closing($video);
            $args=[$this->binary(),'-hide_banner','-loglevel','error','-y','-filter_complex_threads','1'];
            foreach($slides as $i=>$slide) array_push($args,'-loop','1','-framerate','25','-t',$i===count($slides)-1?'3':'5','-i',$slide);
            $filters=[];
            foreach($slides as $i=>$slide) $filters[]='['.$i.':v]scale=1080:1920,setsar=1,fps=25,format=yuv420p,settb=AVTB,setpts=PTS-STARTPTS[v'.$i.']';
            $previous='v0';
            for($i=1;$i<count($slides);$i++) {
                $next='x'.$i;
                $filters[]='['.$previous.'][v'.$i.']xfade=transition=fade:duration=0.6:offset='.number_format(4.4*$i,1,'.','').'['.$next.']';
                $previous=$next;
            }
            array_push($args,'-filter_complex',implode(';',$filters),'-map','['.$previous.']','-an','-c:v','libx264','-preset','veryfast','-crf','23','-threads','2','-g','50','-keyint_min','50','-sc_threshold','0','-pix_fmt','yuv420p','-movflags','+faststart',$directory.'/render.mp4');
            $this->ensureEnabled();
            $process=new Process($args); $process->setTimeout(600); $process->disableOutput(); $process->start();
            while($process->isRunning()) {
                $this->ensureEnabled();
                $process->checkTimeout();
                usleep(1000000);
            }
            if(!$process->isSuccessful()) throw new \Symfony\Component\Process\Exception\ProcessFailedException($process);
            $this->ensureEnabled();
            $this->sources($video);
            if(!is_file($directory.'/render.mp4') || filesize($directory.'/render.mp4')<1000) throw new \RuntimeException('El video no se generó correctamente.');
            rename($directory.'/render.mp4',$directory.'/video.mp4');
        } finally {
            if($process && $process->isRunning()) $process->stop(1);
            foreach($slides as $slide) @unlink($slide);
            @unlink($directory.'/render.mp4');
        }
    }
    private function closing(FacebookVideo $video): string {
        $im=imagecreatetruecolor(1080,1920);
        $bg=imagecolorallocate($im,249,245,236); $ink=imagecolorallocate($im,65,57,49); $gold=imagecolorallocate($im,160,125,66);
        imagefill($im,0,0,$bg);
        $font=base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf');
        $lines=explode("\n",wordwrap($video->brand,22,"\n")); $y=730;
        foreach($lines as $line) { $box=imagettfbbox(44,0,$font,$line); imagettftext($im,44,0,(1080-($box[2]-$box[0]))/2,$y,$ink,$font,$line); $y+=80; }
        imageline($im,320,$y+25,760,$y+25,$gold);
        $texts=['Encuentra tu próxima pieza','Consulta disponibilidad por WhatsApp'];
        if($video->phone) $texts[]=$video->phone;
        $y+=150;
        foreach($texts as $text) { $box=imagettfbbox(27,0,$font,$text); imagettftext($im,27,0,max(30,(1080-($box[2]-$box[0]))/2),$y,$ink,$font,$text); $y+=65; }
        $path=$video->directoryPath().'/closing.jpg'; imagejpeg($im,$path,90); imagedestroy($im); return $path;
    }
}
