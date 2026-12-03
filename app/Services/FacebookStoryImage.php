<?php
namespace App\Services;

use App\FacebookPublication;
use Illuminate\Support\Str;

class FacebookStoryImage
{
    public function available(): bool
    {
        return function_exists('imagecreatetruecolor') && function_exists('imagettftext')
            && is_readable(base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf'));
    }

    public function path(FacebookPublication $row): ?string
    {
        if (!$row->story_asset || !preg_match('/^[a-f0-9-]+\.jpg$/D', $row->story_asset)) return null;
        $path=storage_path('app/facebook-stories/'.$row->story_asset);
        return is_readable($path) && $row->story_asset_hash && hash_equals($row->story_asset_hash,hash_file('sha256',$path)) ? $path : null;
    }

    public function create(string $source, string $name, string $price): array
    {
        if (!$this->available()) throw new \RuntimeException('Story renderer unavailable');
        $info=@getimagesize($source);
        // Bound decompression memory before reading catalogue photographs.
        if (!$info || $info[0]*$info[1] > 16000000) throw new \RuntimeException('Image too large');
        $photo=$info[2] === IMAGETYPE_JPEG ? @imagecreatefromjpeg($source) : @imagecreatefrompng($source);
        if (!$photo) throw new \RuntimeException('Invalid source');
        $canvas=null; $path=null;
        try {
            $canvas=imagecreatetruecolor(1080,1920);
            $ivory=imagecolorallocate($canvas,249,247,242);
            $white=imagecolorallocate($canvas,255,255,255);
            $ink=imagecolorallocate($canvas,35,47,61);
            $gold=imagecolorallocate($canvas,155,122,64);
            imagefill($canvas,0,0,$ivory);
            imagefilledrectangle($canvas,64,395,1016,1395,$white);
            imageline($canvas,100,340,980,340,$gold);
            $font=base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf');
            $this->text($canvas,config('app.name'),230,36,$gold,$font,2);
            $this->text($canvas,'UNA PIEZA PARA TI',320,19,$ink,$font,1);
            $scale=min(880/$info[0],940/$info[1]);
            $w=(int)round($info[0]*$scale); $h=(int)round($info[1]*$scale);
            imagecopyresampled($canvas,$photo,(int)((1080-$w)/2),395+(int)((1000-$h)/2),0,0,$w,$h,$info[0],$info[1]);
            $this->text($canvas,$name,1480,30,$ink,$font,3);
            if ($price !== '') $this->text($canvas,$price,1670,28,$gold,$font,1);
            $this->text($canvas,'Escríbenos para conocer más',1770,22,$ink,$font,1);
            $directory=storage_path('app/facebook-stories');
            if (!is_dir($directory) && !@mkdir($directory,0755,true) && !is_dir($directory)) throw new \RuntimeException('Storage unavailable');
            $file=(string)Str::uuid().'.jpg'; $path=$directory.'/'.$file;
            if (!imagejpeg($canvas,$path,90)) throw new \RuntimeException('Cannot save story');
            return ['story_asset'=>$file,'story_asset_hash'=>hash_file('sha256',$path)];
        } catch (\Throwable $e) {
            if ($path && is_file($path)) @unlink($path);
            throw $e;
        } finally {
            imagedestroy($photo);
            if ($canvas) imagedestroy($canvas);
        }
    }

    private function text($image, string $text, int $y, int $size, int $color, string $font, int $maxLines): void
    {
        $lines=[''];
        foreach (preg_split('/\s+/u',trim($text)) ?: [] as $word) {
            $index=count($lines)-1; $candidate=trim($lines[$index].' '.$word);
            $bounds=imagettfbbox($size,0,$font,$candidate);
            if ($bounds[2]-$bounds[0] > 890 && $lines[$index] !== '') $lines[]=$word;
            else $lines[$index]=$candidate;
        }
        if (count($lines)>$maxLines) { $lines=array_slice($lines,0,$maxLines); $lines[$maxLines-1].='…'; }
        foreach ($lines as $line) {
            $actual=$size; $bounds=imagettfbbox($actual,0,$font,$line);
            while ($bounds[2]-$bounds[0]>920 && $actual>10) $bounds=imagettfbbox(--$actual,0,$font,$line);
            imagettftext($image,$actual,0,(int)((1080-($bounds[2]-$bounds[0]))/2),$y,$color,$font,$line);
            $y+=(int)($size*1.6);
        }
    }
}
