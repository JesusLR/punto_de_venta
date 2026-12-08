<?php
namespace App\Services;
use App\HomepageSetting;

class FacebookConsultation
{
    public function invitation(?string $code = null): string
    {
        $phone=preg_replace('/\D/','',(string)HomepageSetting::getValue('contact_phone',''));
        if (strlen($phone)===13 && strpos($phone,'521')===0) $phone='52'.substr($phone,3);
        elseif (strlen($phone)===10) $phone='52'.$phone;
        $trigger=trim((string)HomepageSetting::getValue('wa_typebot_trigger','JOYERIA')) ?: 'JOYERIA';
        $text=$code ? '¿Te interesa? Escríbenos por WhatsApp con la referencia '.$code.' para consultar detalles y disponibilidad.'
            : '¿Te gustó alguna pieza? Escríbenos por WhatsApp indicando su referencia o nombre; con gusto te orientamos.';
        if (preg_match('/^[1-9][0-9]{7,14}$/D',$phone)) {
            $message=$code ? $trigger.': CODIGO '.$code : $trigger;
            $text.="\nhttps://wa.me/".$phone.'?text='.rawurlencode($message);
        }
        return $text;
    }
}
