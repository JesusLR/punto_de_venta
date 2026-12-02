<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\FacebookPublisher;

class PublishFacebookProducts extends Command
{
    protected $signature = 'facebook:dispatch';
    protected $description = 'Procesa solo los horarios de Facebook que corresponden al minuto actual';

    public function handle(FacebookPublisher $publisher)
    {
        $this->info('Publicaciones procesadas: '.$publisher->dispatch());
        return 0;
    }
}
