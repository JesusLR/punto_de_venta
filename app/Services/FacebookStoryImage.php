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

    public function create(string $source, string $name, string $price, string $material = '', string $reference = ''): array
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
            $white=imagecolorallocate($canvas,255,255,255);
            $ink=imagecolorallocate($canvas,35,47,61);
            $gold=imagecolorallocate($canvas,154,119,62);
            $champagne=imagecolorallocate($canvas,229,217,194);
            $softGold=imagecolorallocate($canvas,225,203,163);
            // A warm paper background and restrained jewellery-inspired details.
            for ($y=0;$y<1920;$y++) {
                $step=$y/1919;
                $color=imagecolorallocate($canvas,(int)(251-7*$step),(int)(249-8*$step),(int)(245-10*$step));
                imageline($canvas,0,$y,1079,$y,$color);
            }
            imagearc($canvas,-50,195,580,580,270,90,$champagne);
            imagearc($canvas,-50,195,615,615,270,90,$champagne);
            imagearc($canvas,1130,1730,600,600,90,270,$champagne);
            imagearc($canvas,1130,1730,635,635,90,270,$champagne);
            $font=base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf');
            $serif=base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSerif.ttf');
            if (!is_readable($serif)) $serif=$font;
            $logoPath=public_path('img/apple-touch-icon.png');
            $logo=is_readable($logoPath) ? @imagecreatefrompng($logoPath) : false;
            if ($logo) {
                imagecopyresampled($canvas,$logo,480,128,0,0,120,120,imagesx($logo),imagesy($logo));
                imagedestroy($logo);
            } else {
                imagepolygon($canvas,[540,156,566,180,540,214,514,180],4,$gold);
                imageline($canvas,514,180,566,180,$gold);
                imageline($canvas,529,180,540,214,$gold);
                imageline($canvas,551,180,540,214,$gold);
            }
            $this->text($canvas,config('app.name'),305,33,$ink,$serif,2);
            $this->text($canvas,'DETALLES QUE ENAMORAN',397,17,$gold,$font,1);
            imageline($canvas,325,425,490,425,$champagne);
            imagefilledpolygon($canvas,[540,418,547,425,540,432,533,425],4,$gold);
            imageline($canvas,590,425,755,425,$champagne);
            $shadow=imagecolorallocate($canvas,231,226,217);
            $this->rounded($canvas,64,463,1016,1341,42,$shadow);
            $this->rounded($canvas,64,450,1016,1328,42,$champagne);
            $this->rounded($canvas,66,452,1014,1326,40,$white);
            $scale=min(884/$info[0],810/$info[1]);
            $w=(int)round($info[0]*$scale); $h=(int)round($info[1]*$scale);
            imagecopyresampled($canvas,$photo,(int)((1080-$w)/2),450+(int)((878-$h)/2),0,0,$w,$h,$info[0],$info[1]);
            if(trim($reference)!=='') $this->text($canvas,'Referencia · '.trim($reference),1372,14,imagecolorallocate($canvas,128,119,104),$font,1);
            $this->text($canvas,$name,1410,29,$ink,$serif,3);
            if (trim($material) !== '') $this->text($canvas,'Material: '.trim($material),1538,17,$gold,$font,1);
            if ($price !== '') {
                $this->rounded($canvas,170,1560,910,1656,30,$ink);
                $this->text($canvas,$price,1621,27,$softGold,$font,1);
            } else {
                imageline($canvas,440,1606,640,1606,$champagne);
            }
            $this->text($canvas,'¿TE GUSTÓ ESTA PIEZA?',1740,18,$gold,$font,1);
            $this->text($canvas,'Escríbenos, será un gusto atenderte',1791,22,$ink,$font,1);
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

    private function rounded($image, int $left, int $top, int $right, int $bottom, int $radius, int $color): void
    {
        imagefilledrectangle($image,$left+$radius,$top,$right-$radius,$bottom,$color);
        imagefilledrectangle($image,$left,$top+$radius,$right,$bottom-$radius,$color);
        foreach ([[$left+$radius,$top+$radius],[$right-$radius,$top+$radius],[$left+$radius,$bottom-$radius],[$right-$radius,$bottom-$radius]] as $point) {
            imagefilledellipse($image,$point[0],$point[1],$radius*2,$radius*2,$color);
        }
    }
}
