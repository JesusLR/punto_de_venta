<?php
namespace App\Console\Commands;

use App\Services\{FacebookAutomationReport, FacebookPhotoClient};
use Carbon\Carbon;
use Illuminate\Console\Command;

class FacebookAutomationMonitor extends Command
{
    protected $signature='facebook:monitor {--weekly : Guardar el resumen de la semana anterior sin consultar Meta}';
    protected $description='Actualizar avisos de conexión o el resumen semanal de Facebook';

    public function handle(FacebookAutomationReport $reports, FacebookPhotoClient $client)
    {
        if ($this->option('weekly')) {
            $end=Carbon::now('America/Mexico_City')->startOfWeek()->utc();
            $start=$end->copy()->subWeek();
            $reports->save('week:'.$start->copy()->timezone('America/Mexico_City')->toDateString(),$reports->summary($start,$end));
            $this->info('Resumen semanal guardado. No se contactó a Meta.');
            return 0;
        }
        $result=$client->checkPage();
        $reports->save('health',$result);
        $this->line($result['message']);
        return $result['ok'] ? 0 : 1;
    }
}
