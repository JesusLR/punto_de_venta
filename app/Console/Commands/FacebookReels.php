<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use App\Services\FacebookReelScheduler;
class FacebookReels extends Command
{
    protected $signature='facebook:reels {--simulate : Simula los pendientes listos sin contactar a Meta}';
    protected $description='Prepara y envía los reels automáticos del calendario';
    public function handle(FacebookReelScheduler $scheduler) {
        $lock=fopen(storage_path('app/facebook-reels.lock'),'c');
        if(!$lock) return 1;
        if(!flock($lock,LOCK_EX|LOCK_NB)) {fclose($lock);return 0;}
        try {
            if(!$this->option('simulate')) $scheduler->reconcile();
            $prepared=$scheduler->prepare();
            $sent=$scheduler->dispatch((bool)$this->option('simulate'));
            $this->info('Reels preparados: '.$prepared.'. Envíos procesados: '.$sent.'.');
            return 0;
        } finally {flock($lock,LOCK_UN);fclose($lock);}
    }
}
