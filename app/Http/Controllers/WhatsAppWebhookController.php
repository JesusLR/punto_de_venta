<?php
namespace App\Http\Controllers;
use App\Services\TypebotGateway;
use Illuminate\Http\Request;
class WhatsAppWebhookController extends Controller
{
    public function handle(Request $request, TypebotGateway $gateway)
    {
        $secret = (string) config('whatsapp_typebot.webhook_secret');
        abort_if(strlen($secret) < 32, 503, 'Webhook signing secret is not configured');
        $raw = $request->getContent();
        abort_if(strlen($raw) > 65536, 413);
        $expected = 'sha256='.hash_hmac('sha256', $raw, $secret);
        abort_unless(hash_equals($expected, (string) $request->header('X-OpenWA-Signature', '')), 401);
        $envelope = json_decode($raw, true);
        abort_unless(is_array($envelope), 422);
        $session = $gateway->sessionId();
        abort_unless($session !== '' && ($envelope['sessionId'] ?? null) === $session, 403);
        $event = $envelope['event'] ?? '';
        abort_unless(is_string($event) && $request->header('X-OpenWA-Event') === $event, 422);
        return response()->json(['success' => true, 'processed' => $gateway->ingest($envelope)]);
    }
}
