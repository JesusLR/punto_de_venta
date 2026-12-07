<?php
namespace App\Http\Controllers;
use App\HomepageSetting;
use App\WhatsAppBotSession;
use App\WhatsAppBotEvent;
use App\Services\{TypebotClient, TypebotGateway, OpenWaService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class WhatsAppTypebotController extends Controller
{
    public function __construct() { $this->middleware('auth'); $this->middleware('permission:manage_whatsapp'); }
    public function index(TypebotClient $client, TypebotGateway $gateway)
    {
        return view('whatsapp.typebot', ['settings' => $client->configuration(), 'sessionId' => $gateway->sessionId(), 'hasSecret' => strlen((string)config('whatsapp_typebot.webhook_secret')) >= 32, 'conversations' => WhatsAppBotSession::where('session_id', $gateway->sessionId())->latest('updated_at')->paginate(20), 'failedEvents' => WhatsAppBotEvent::where('status', 'failed')->count()]);
    }
    public function save(Request $request, TypebotGateway $gateway)
    {
        $data = $request->validate([
            'enabled' => 'required|in:0,1', 'host' => ['nullable','string','max:255',function($a,$v,$fail) { if ($v && !TypebotClient::validHost($v)) $fail('Usa el origen público HTTPS de Typebot, sin rutas ni credenciales.'); }],
            'public_id' => 'nullable|regex:/^[a-zA-Z0-9_-]{1,150}$/D', 'trigger' => 'required|regex:/^[a-zA-Z0-9_ -]{3,40}$/D', 'timeout' => 'required|integer|between:5,120',
        ]);
        if ($data['enabled'] === '1' && (empty($data['host']) || empty($data['public_id']) || !$gateway->sessionId() || strlen((string)config('whatsapp_typebot.webhook_secret')) < 32)) return back()->withErrors(['enabled' => 'Completa Typebot, selecciona una sesión de WhatsApp y configura OPENWA_WEBHOOK_SECRET antes de activar.'])->withInput();
        DB::transaction(function () use ($data) {
            foreach (['enabled','host','public_id','trigger','timeout'] as $key) HomepageSetting::setValue('wa_typebot_'.$key, $data[$key] ?? '');
            // Every configuration change requires fresh opt-in and invalidates queued turns.
            WhatsAppBotSession::whereNotIn('state', ['excluded','human'])->each(function($bot) { app(TypebotGateway::class)->reset($bot, 'inactive'); });
        });
        return back()->with('mensaje', 'Configuración de Typebot guardada. Los chats necesitan activación explícita.');
    }
    public function state(Request $request, TypebotGateway $gateway)
    {
        $data = $request->validate(['id' => 'required|integer', 'state' => 'required|in:inactive,human,excluded']);
        DB::transaction(function () use ($data, $gateway) {
            $bot = WhatsAppBotSession::where('session_id', $gateway->sessionId())->whereKey($data['id'])->lockForUpdate()->firstOrFail();
            $gateway->reset($bot, $data['state']);
        });
        return back()->with('mensaje', 'Estado actualizado. Reactivar permite iniciar con la palabra clave; no envía mensajes.');
    }
    public function exclude(Request $request, TypebotGateway $gateway)
    {
        $data = $request->validate(['phone' => 'required|regex:/^[1-9][0-9]{7,14}$/D']);
        abort_if(!$gateway->sessionId(), 422, 'Selecciona una sesión de WhatsApp');
        $bot = WhatsAppBotSession::firstOrCreate(['session_id' => $gateway->sessionId(), 'chat_id' => $data['phone'].'@c.us']);
        DB::transaction(function () use ($bot, $gateway) { $locked = WhatsAppBotSession::whereKey($bot->id)->lockForUpdate()->firstOrFail(); $gateway->reset($locked, 'excluded'); });
        return back()->with('mensaje', 'Contacto excluido. Si WhatsApp usa un identificador privado @lid, excluye también ese chat desde la lista.');
    }
    public function webhook(OpenWaService $openwa, TypebotGateway $gateway)
    {
        $secret = (string)config('whatsapp_typebot.webhook_secret');
        abort_if(strlen($secret) < 32 || !$gateway->sessionId(), 422, 'Configura el secreto y selecciona una sesión.');
        $url = rtrim(config('app.url'), '/').'/api/whatsapp/webhook';
        // abort_unless(strpos($url, 'https://') === 0, 422, 'APP_URL debe ser una URL pública HTTPS para registrar el webhook.');
        $openwa->registerTypebotWebhook($gateway->sessionId(), $url, $secret);
        return back()->with('mensaje', 'Webhook registrado en OpenWA. Solo se procesan chats activados.');
    }
}
