<?php
namespace App\Services;

use Illuminate\Support\Facades\Http;

class FacebookPhotoClient
{
    public function ready(): bool
    {
        return (bool) config('facebook_publications.allow_live')
            && $this->configured();
    }

    private function configured(): bool
    {
        return preg_match('/^[0-9]+$/D', (string) config('facebook_publications.page_id'))
            && preg_match('/^v[0-9]+\.0$/D', (string) config('facebook_publications.version'))
            && strlen((string) config('facebook_publications.page_token')) > 0;
    }

    public function checkPage(): array
    {
        if (!$this->configured()) return ['ok' => false, 'message' => 'Falta configurar el ID de página, token o versión en el servidor.'];
        try {
            // Read-only identity check. It works even while live publishing is disabled.
            $response = Http::withToken(config('facebook_publications.page_token'))->acceptJson()
                ->withOptions(['connect_timeout' => 5, 'timeout' => 15, 'allow_redirects' => false])
                ->get('https://graph.facebook.com/'.config('facebook_publications.version').'/me', ['fields' => 'id']);
            $data = $response->json();
            if ($response->successful() && is_array($data) && !isset($data['error']) && isset($data['id']) && is_scalar($data['id'])
                && preg_match('/^[0-9]{1,50}$/D', (string) $data['id'])) {
                if ((string) $data['id'] !== (string) config('facebook_publications.page_id')) {
                    return ['ok' => false, 'message' => 'El token identifica otra página o un usuario. Obtén el token de la misma página indicada en FACEBOOK_PAGE_ID.'];
                }
                return ['ok' => true, 'message' => 'El token identifica la página configurada. No se publicó nada. Esta consulta no comprueba los permisos de escritura.'];
            }
            if (isset($data['error']) && is_array($data['error'])) {
                return ['ok' => false, 'message' => $this->rejectionReason($response->status(), $data['error'])];
            }
            return ['ok' => false, 'message' => 'Meta no devolvió una identidad válida. No se publicó nada.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'No se pudo consultar Meta. Revisa la conexión HTTPS del servidor. No se publicó nada.'];
        }
    }

    private function rejectionReason(int $http, array $error): string
    {
        $code = isset($error['code']) && is_numeric($error['code']) ? (int) $error['code'] : 0;
        $subcode = isset($error['error_subcode']) && is_numeric($error['error_subcode']) ? ', subcódigo '.(int) $error['error_subcode'] : '';
        $prefix = 'Meta rechazó la solicitud (HTTP '.$http.', código '.$code.$subcode.'). ';
        // Match known error phrases, but return ONLY fixed text. Never echo Meta's message.
        $message = isset($error['message']) && is_string($error['message']) ? strtolower($error['message']) : '';
        if ($code === 190 || $code === 102) return $prefix.'El token venció, fue revocado o no es válido. Genera un token nuevo de la página.';
        if (strpos($message, 'page access token') !== false) return $prefix.'Esta operación requiere un token de página; no uses un token de usuario o de aplicación.';
        if (strpos($message, 'unsupported post request') !== false || strpos($message, 'object with id') !== false) {
            return $prefix.'El objeto de destino no está disponible para este token o no admite la operación. Verifica que el ID sea de la página y que el token pertenezca a ella.';
        }
        if ($code === 10 || ($code >= 200 && $code <= 299) || strpos($message, 'permission') !== false || strpos($message, 'pages_manage_posts') !== false || strpos($message, 'pages_read_engagement') !== false) {
            return $prefix.'Revisa pages_manage_posts, pages_read_engagement y pages_show_list, el acceso a la página y la tarea CREATE_CONTENT de quien autorizó.';
        }
        if (strpos($message, 'image') !== false || strpos($message, 'upload file') !== false || strpos($message, 'source') !== false) {
            return $prefix.'Meta rechazó un parámetro relacionado con la fotografía. Revisa su formato, contenido y tamaño.';
        }
        return $prefix.($code === 100 ? 'Meta considera inválido un parámetro. ' : '').'Ejecuta php artisan facebook:check para comprobar la página y el token sin publicar.';
    }

    public function publish(string $path, string $caption): array
    {
        if (!$this->ready()) return ['status' => 'failed', 'reason' => 'Envío real deshabilitado o configuración del servidor incompleta.'];
        $stream = @fopen($path, 'rb');
        if (!$stream) return ['status' => 'failed', 'reason' => 'No se pudo leer la foto. No se realizó el envío.'];
        try {
            // One request, no retries or redirects. Never persist/log raw responses or exceptions.
            $response = Http::withToken(config('facebook_publications.page_token'))->acceptJson()
                ->withOptions(['connect_timeout' => 5, 'timeout' => 30, 'allow_redirects' => false])
                ->attach('source', $stream, basename($path))
                ->post('https://graph.facebook.com/'.config('facebook_publications.version').'/'.config('facebook_publications.page_id').'/photos', [
                    'caption' => $caption, 'published' => 'true',
                ]);
            $data = $response->json();
            if ($response->successful() && is_array($data) && !isset($data['error'])
                && isset($data['id']) && preg_match('/^[0-9]+$/D', (string) $data['id'])) {
                $post = isset($data['post_id']) && preg_match('/^[0-9]+_[0-9]+$/D', (string) $data['post_id']) ? (string) $data['post_id'] : (string) $data['id'];
                return ['status' => 'published', 'facebook_id' => $post, 'facebook_photo_id' => (string) $data['id'], 'reason' => null];
            }
            if ($response->status() >= 400 && $response->status() < 500 && isset($data['error']['code']) && is_numeric($data['error']['code'])) {
                return ['status' => 'failed', 'reason' => mb_substr($this->rejectionReason($response->status(), $data['error']), 0, 255)];
            }
            return ['status' => 'uncertain', 'reason' => 'Meta no confirmó el resultado. Revisa la página antes de resolver este envío.'];
        } catch (\Throwable $e) {
            return ['status' => 'uncertain', 'reason' => 'La conexión no permitió confirmar el resultado. Revisa la página; no se reintentará automáticamente.'];
        } finally {
            if (is_resource($stream)) fclose($stream);
        }
    }

    public function publishMany(array $photos, string $caption, callable $recordUpload, callable $stillValid): array
    {
        if (!$this->ready()) return ['status' => 'failed', 'reason' => 'Envío real deshabilitado o configuración del servidor incompleta.'];
        if (count($photos) < 1 || count($photos) > \App\FacebookPublicationSlot::MAX_PRODUCTS) return ['status' => 'failed', 'reason' => 'El conjunto debe contener de 1 a 20 fotos.'];
        $ids = [];
        $base = 'https://graph.facebook.com/'.config('facebook_publications.version').'/'.config('facebook_publications.page_id');
        try {
            foreach ($photos as $photo) {
                if (!$stillValid() || !$this->ready()) return ['status' => 'skipped', 'reason' => 'Cambió la disponibilidad o configuración durante la carga. No se publicó el conjunto.'];
                $stream = @fopen($photo['path'], 'rb');
                if (!$stream) return ['status' => 'skipped', 'reason' => 'No se pudo leer una foto. No se publicó el conjunto.'];
                try {
                    $response = Http::withToken(config('facebook_publications.page_token'))->acceptJson()
                        ->withOptions(['connect_timeout' => 5, 'timeout' => 30, 'allow_redirects' => false])
                        ->attach('source', $stream, basename($photo['path']))
                        ->post($base.'/photos', ['published' => 'false', 'caption' => $photo['caption']]);
                } finally {
                    if (is_resource($stream)) fclose($stream);
                }
                $data = $response->json();
                if (!$response->successful() || !is_array($data) || isset($data['error']) || !isset($data['id']) || !is_scalar($data['id']) || !preg_match('/^[0-9]{1,50}$/D', (string) $data['id'])) {
                    return $this->multiFailure($response);
                }
                $ids[] = (string) $data['id'];
                $recordUpload($photo['item_id'], (string) $data['id']);
            }
            // All stock/photos/text are checked again after uploads, before the only public post.
            if (!$stillValid() || !$this->ready()) return ['status' => 'skipped', 'reason' => 'Cambió un producto o la configuración tras cargar las fotos. No se publicó el conjunto.'];
            $response = Http::withToken(config('facebook_publications.page_token'))->acceptJson()->asForm()
                ->withOptions(['connect_timeout' => 5, 'timeout' => 30, 'allow_redirects' => false])
                ->post($base.'/feed', ['message' => $caption, 'attached_media' => json_encode(array_map(function ($id) { return ['media_fbid' => $id]; }, $ids))]);
            $data = $response->json();
            if ($response->successful() && is_array($data) && !isset($data['error']) && isset($data['id']) && is_scalar($data['id']) && preg_match('/^[0-9]+(?:_[0-9]+)?$/D', (string) $data['id'])) {
                return ['status' => 'published', 'facebook_id' => (string) $data['id'], 'reason' => null];
            }
            return $this->multiFailure($response);
        } catch (\Throwable $e) {
            return ['status' => 'uncertain', 'reason' => 'No se confirmó el resultado del conjunto. Revisa Facebook antes de resolver; no habrá reintento automático.'];
        }
    }

    public function publishStory(string $path, callable $recordUpload, callable $stillValid): array
    {
        if (!$this->ready()) return ['status'=>'failed','reason'=>'Envío real deshabilitado o configuración del servidor incompleta.'];
        $base='https://graph.facebook.com/'.config('facebook_publications.version').'/'.config('facebook_publications.page_id');
        try {
            if (!$stillValid()) return ['status'=>'skipped','reason'=>'Cambió la pieza antes de cargar la historia.'];
            $stream=@fopen($path,'rb');
            if (!$stream) return ['status'=>'skipped','reason'=>'No se pudo leer la imagen de la historia.'];
            try {
                // A fresh unpublished photo per story; never reuse a feed media ID.
                $response=Http::withToken(config('facebook_publications.page_token'))->acceptJson()
                    ->withOptions(['connect_timeout'=>5,'timeout'=>30,'allow_redirects'=>false])
                    ->attach('source',$stream,basename($path))->post($base.'/photos',['published'=>'false']);
            } finally { if (is_resource($stream)) fclose($stream); }
            $data=$response->json();
            if (!$response->successful() || !is_array($data) || isset($data['error']) || !isset($data['id']) || !is_scalar($data['id']) || !preg_match('/^[0-9]{1,50}$/D',(string)$data['id'])) return $this->multiFailure($response);
            $photoId=(string)$data['id'];
            $recordUpload($photoId);
            if (!$this->ready() || !$stillValid()) return ['status'=>'skipped','reason'=>'Cambió la pieza o configuración tras cargar la foto. No se publicó la historia.'];
            $response=Http::withToken(config('facebook_publications.page_token'))->acceptJson()->asForm()
                ->withOptions(['connect_timeout'=>5,'timeout'=>30,'allow_redirects'=>false])
                ->post($base.'/photo_stories',['photo_id'=>$photoId]);
            $data=$response->json();
            if ($response->successful() && is_array($data) && !isset($data['error']) && ($data['success'] ?? null) === true
                && isset($data['post_id']) && is_scalar($data['post_id']) && preg_match('/^[0-9]+(?:_[0-9]+)?$/D',(string)$data['post_id'])) {
                return ['status'=>'published','facebook_id'=>(string)$data['post_id'],'facebook_photo_id'=>$photoId,'reason'=>null];
            }
            return $this->multiFailure($response);
        } catch (\Throwable $e) {
            return ['status'=>'uncertain','reason'=>'No se confirmó el resultado de la historia. Revisa Facebook; no se reintentará automáticamente.'];
        }
    }

    private function multiFailure($response): array
    {
        $data = $response->json();
        $error = is_array($data) ? ($data['error'] ?? null) : null;
        if ($response->status() >= 400 && $response->status() < 500 && is_array($error) && isset($error['code']) && is_numeric($error['code'])) {
            return ['status' => 'failed', 'reason' => mb_substr($this->rejectionReason($response->status(), $error), 0, 255)];
        }
        return ['status' => 'uncertain', 'reason' => 'Meta no confirmó el resultado del conjunto. Revisa la página; no se reintentará automáticamente.'];
    }
}
