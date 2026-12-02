<?php
namespace App\Services;

use Illuminate\Validation\ValidationException;

class FacebookTemplateValidator
{
    public function validate(string $photo, ?string $post): void
    {
        preg_match_all('/\{([^{}]+)\}/u', $photo, $matches);
        if (array_diff($matches[1], FacebookCatalog::FIELDS) || strpos($photo, '{descripcion}') === false) {
            throw ValidationException::withMessages(['template' => 'Incluye {descripcion} y utiliza únicamente los campos indicados.']);
        }
        if ($post !== null) {
            preg_match_all('/\{([^{}]+)\}/u', $post, $matches);
            if (array_diff($matches[1], FacebookCatalog::POST_FIELDS)) {
                throw ValidationException::withMessages(['post_template' => 'El texto general admite únicamente {tienda}, {catalogo} y {cantidad}.']);
            }
        }
    }
}
