<?php
namespace App\Jobs;
use App\Services\{TypebotGateway, TypebotClient, OpenWaService};
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
class ProcessTypebotEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public $eventId; public $tries = 1; public $timeout = 90;
    public function __construct(int $eventId) { $this->eventId = $eventId; $this->onConnection('typebot'); $this->onQueue('whatsapp-typebot'); }
    public function handle(TypebotGateway $gateway, TypebotClient $client, OpenWaService $openwa) { $gateway->process($this->eventId, $client, $openwa); }
    public function failed(\Throwable $error)
    {
        $event = \App\WhatsAppBotEvent::find($this->eventId);
        if (!$event || $event->status !== 'pending') return;
        \Illuminate\Support\Facades\DB::transaction(function () use ($event) {
            $bot = \App\WhatsAppBotSession::whereKey($event->bot_session_id)->lockForUpdate()->first();
            if ($bot && !in_array($bot->state, ['excluded', 'human'])) app(TypebotGateway::class)->reset($bot, 'human');
            $event->status = 'failed'; $event->payload = null; $event->save();
        });
    }
}
