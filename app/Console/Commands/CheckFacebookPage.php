<?php
namespace App\Console\Commands;

use App\Services\FacebookPhotoClient;
use Illuminate\Console\Command;

class CheckFacebookPage extends Command
{
    protected $signature = 'facebook:check';
    protected $description = 'Consulta la identidad del token de Facebook sin publicar ni mostrar credenciales';

    public function handle(FacebookPhotoClient $client)
    {
        $result = $client->checkPage();
        $this->line($result['message']);
        return $result['ok'] ? 0 : 1;
    }
}
