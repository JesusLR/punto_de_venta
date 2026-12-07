<?php
namespace App\Services;
use App\HomepageSetting;
use App\WhatsAppBotSession;
use App\WhatsAppBotEvent;
use App\Jobs\ProcessTypebotEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
class TypebotGateway
{
    public function sessionId(): string { return (string) (HomepageSetting::getValue('wa_session_id') ?: config('services.openwa.session_id', '')); }
    public static function isTrigger(string $text, string $trigger): bool
    {
        $text = mb_strtoupper(trim($text)); $trigger = mb_strtoupper(trim($trigger));
        return $trigger !== '' && ($text === $trigger || strpos($text, $trigger.':') === 0);
    }
    public function ingest(array $envelope): bool
    {
        $config = app(TypebotClient::class)->configuration();
        if (!$config['enabled']) return false;
        $event = $envelope['event'] ?? ''; $data = $envelope['data'] ?? null;
        if (!in_array($event, ['message.received', 'message.sent']) || !is_array($data)) return false;
        $chat = $data['chatId'] ?? ''; $messageId = $data['id'] ?? ''; $body = $data['body'] ?? '';
        $outbound = $event === 'message.sent';
        if (!is_string($chat) || !preg_match('/^[0-9]{5,30}@(c\.us|s\.whatsapp\.net|lid)$/D', $chat) || !empty($data['isGroup']) || !empty($data['isStatusBroadcast'])) return false;
        if (!$outbound && (!empty($data['fromMe']) || !in_array($data['type'] ?? '', ['text', 'chat']))) return false;
        if (!is_string($messageId) || $messageId === '' || strlen($messageId) > 500 || !is_string($body) || mb_strlen($body) > 4000) return false;
        $timestamp = $data['timestamp'] ?? null;
        if (!is_numeric($timestamp)) return false;
        $timestamp = (float) $timestamp; if ($timestamp > 100000000000) $timestamp /= 1000;
        if (abs(time() - $timestamp) > config('whatsapp_typebot.max_message_age_seconds', 300)) return false;
        $session = $envelope['sessionId'];
        $existing = WhatsAppBotSession::where('session_id', $session)->where('chat_id', $chat)->first();
        if ($existing && $existing->state === 'excluded') return false;
        if ($existing && $outbound && $existing->state === 'inactive' && !WhatsAppBotEvent::where('bot_session_id', $existing->id)->where('status', 'pending')->exists()) return false;
        $trigger = self::isTrigger($body, $config['trigger']);
        // No record, lead, body log or external request for unrelated personal conversations.
        if (!$existing && ($outbound || !$trigger)) return false;
        if ($existing && !$outbound && $existing->state === 'human') return false;
        if ($existing && !$outbound && $existing->state === 'inactive' && !$trigger) return false;
        return DB::transaction(function () use ($session, $chat, $body, $messageId, $event, $timestamp) {
            $bot = WhatsAppBotSession::firstOrCreate(['session_id' => $session, 'chat_id' => $chat], ['state' => 'inactive']);
            $bot = WhatsAppBotSession::whereKey($bot->id)->lockForUpdate()->firstOrFail();
            if (in_array($bot->state, ['excluded', 'human']) && $event !== 'message.sent') return false;
            if ($bot->state === 'excluded') return false;
            if ($event === 'message.sent') {
                // Check after locking: the worker may have just committed this bot send ID.
                $context = $bot->context;
                if (!in_array($messageId, $context['sent_ids'] ?? [], true)) $this->reset($bot, 'human');
                return true; // Never store the owner's personal outgoing message body.
            }
            $fingerprint = hash('sha256', $session.'|'.$chat.'|'.$event.'|'.$messageId);
            if (WhatsAppBotEvent::where('fingerprint', $fingerprint)->exists()) return false;
            $record = WhatsAppBotEvent::create(['bot_session_id' => $bot->id, 'fingerprint' => $fingerprint, 'event' => $event, 'revision' => $bot->revision, 'payload' => ['body' => $body, 'id' => $messageId, 'timestamp' => $timestamp]]);
            // Always a durable dedicated database queue, regardless of QUEUE_CONNECTION=sync.
            ProcessTypebotEvent::dispatch($record->id);
            return true;
        });
    }
    public function process(int $eventId, TypebotClient $client, OpenWaService $openwa): void
    {
        DB::transaction(function () use ($eventId, $client, $openwa) {
            $event = WhatsAppBotEvent::findOrFail($eventId);
            $bot = WhatsAppBotSession::whereKey($event->bot_session_id)->lockForUpdate()->firstOrFail();
            $event = WhatsAppBotEvent::whereKey($eventId)->lockForUpdate()->firstOrFail();
            if ($event->status !== 'pending') return;
            $data = $event->payload; $context = $bot->context;
            $stage='typebot_request';
            try {
                $config = $client->configuration();
                if (!$config['enabled'] || $bot->session_id !== $this->sessionId() || $event->revision !== $bot->revision || $bot->state === 'excluded') { $this->finish($event, 'ignored'); return; }
                if ($event->event === 'message.sent') {
                    if (!in_array($data['id'], $context['sent_ids'] ?? [], true) && in_array($bot->state, ['active', 'human'])) {
                        $this->reset($bot, 'human');
                    }
                    $this->finish($event, 'done'); return;
                }
                if ($bot->state === 'human' || abs(time() - $data['timestamp']) > config('whatsapp_typebot.max_message_age_seconds', 300)) { $this->finish($event, 'ignored'); return; }
                $body = trim($data['body']); $upper = mb_strtoupper($body);
                $trigger = self::isTrigger($body, $config['trigger']);
                $expired = $bot->last_activity_at && $bot->last_activity_at->lt(now()->subMinutes($config['timeout']));
                if ($expired) { $this->reset($bot, 'inactive', false); $context = []; }
                if ($bot->state !== 'active' && !$trigger) { $this->finish($event, 'ignored'); return; }
                if (in_array($upper, ['SALIR', 'CANCELAR'])) { $this->reset($bot, 'inactive'); $this->finish($event, 'done'); return; }
                if (in_array($upper, ['AGENTE', 'ASESOR', 'HUMANO'])) { $this->reset($bot, 'human'); $this->finish($event, 'done'); return; }
                if ($trigger) $context = ['sent_ids'=>$context['sent_ids'] ?? []];
                $restart=in_array($upper,['MENU','MENÚ'],true);
                if ($restart) $context=['sent_ids'=>$context['sent_ids'] ?? []];
                $lookupBody=$trigger && strpos($body,':')!==false ? trim(substr($body,strpos($body,':')+1)) : $body;
                $command=preg_match('/^C[ÓO]DIGO(?:\s*:\s*|\s+)(.+)$/iu',$lookupBody,$match) ? trim($match[1]) : null;
                $pendingCode=!empty($context['awaiting_product_code']) && !$trigger && !$restart;
                if ($command!==null || $pendingCode) {
                    $stage='catalog_lookup';
                    $code=$command ?? $body;
                    $reply=app(WhatsAppCatalogService::class)->reply($code);
                    $stage='openwa_send';
                    $this->send($bot,$openwa,$reply,$event->fingerprint.'-catalog',$context);
                    $bot->state='active'; $bot->last_activity_at=now();
                    if (!$pendingCode) {
                        $this->send($bot,$openwa,'Puedes consultar otra pieza con CODIGO seguido del código, escribir MENU para volver al inicio o AGENTE para atención personal.',$event->fingerprint.'-catalog-help',$context);
                        $bot->context=$context; $bot->save(); $this->finish($event,'done'); return;
                    }
                    // Resume the text-input branch so Typebot returns to its menu.
                    $body=$code; unset($context['awaiting_product_code']);
                }
                $answer = $body;
                if (!empty($context['choices']) && !$trigger) {
                    if (ctype_digit($body) && (int) $body > 0 && isset($context['choices'][(int) $body - 1])) $answer = $context['choice_values'][(int)$body-1] ?? $context['choices'][(int) $body - 1];
                    elseif (!in_array($body, $context['choices'], true)) { $this->send($bot, $openwa, 'Responde con el número de una opción, AGENTE o SALIR.', $event->fingerprint.'-choice', $context); $bot->context = $context; $bot->save(); $this->finish($event, 'done'); return; }
                    else { $index=array_search($body,$context['choices'],true); $answer=$context['choice_values'][$index] ?? $body; }
                }
                $stage='typebot_request';
                $reply = $client->turn($context['typebot_id'] ?? null, $answer, ['waChatId' => $bot->chat_id, 'waNumber' => strpos($bot->chat_id, '@lid') === false ? explode('@', $bot->chat_id)[0] : ''] + app(WhatsAppCatalogService::class)->variables());
                $stage='typebot_render';
                $rendered = $client->render($reply);
                $context['typebot_id'] = $reply['sessionId']; $context['choices'] = $rendered['choices'];
                $context['choice_values']=$rendered['choice_values']; $context['awaiting_product_code']=$rendered['awaiting_product_code'];
                $bot->state = 'active';
                $stage='openwa_send';
                foreach ($rendered['texts'] as $i => $text) $this->send($bot, $openwa, $text, $event->fingerprint.'-'.$i, $context);
                $bot->context = $context; $bot->last_activity_at = now();
                if ($rendered['finished']) { $bot->state = 'inactive'; unset($context['typebot_id'], $context['choices']); $bot->context = $context; }
                $bot->save(); $this->finish($event, 'done');
            } catch (\Throwable $error) {
                // Unknown delivery is never retried automatically: stop to avoid duplicated answers.
                $this->reset($bot, 'human'); $this->finish($event, 'failed');
                $message=['typebot_request'=>'No se pudo consultar Typebot. Revisa URL, ID público, publicación del flujo y conectividad.',
                    'typebot_render'=>'Typebot devolvió una respuesta vacía o un bloque no compatible. Revisa el flujo publicado.',
                    'openwa_send'=>'No se confirmó el envío por OpenWA. Revisa la sesión y las credenciales antes de reactivar.',
                    'catalog_lookup'=>'No se pudo consultar el catálogo. Revisa las tablas y conexión de base de datos.'][$stage];
                if ($stage==='typebot_request' && preg_match('/^Typebot HTTP [0-9]{3}$/D',$error->getMessage())) $message.=' '.$error->getMessage().'.';
                $bot->context=['last_error'=>$message]; $bot->save();
                Log::warning('Typebot conversation paused after processing failure.', ['bot_session_id' => $bot->id, 'event_id' => $event->id, 'stage'=>$stage, 'exception' => get_class($error)]);
            }
        });
    }
    private function send(WhatsAppBotSession $bot, OpenWaService $openwa, string $text, string $key, array &$context): void
    {
        $response = $openwa->sendIntegrationText($bot->session_id, $bot->chat_id, $text, $key);
        $id = $response->json()['id'] ?? null;
        if (!is_string($id) || $id === '') throw new \RuntimeException('Missing outgoing message id');
        $context['sent_ids'] = array_slice(array_merge($context['sent_ids'] ?? [], [$id]), -50);
    }
    private function finish(WhatsAppBotEvent $event, string $status): void { $event->status = $status; $event->payload = null; $event->save(); }
    public function reset(WhatsAppBotSession $bot, string $state, bool $bump = true): void
    {
        $bot->state = $state; $bot->context = []; $bot->last_activity_at = null;
        if ($bump) $bot->revision++;
        $bot->save();
    }
}
