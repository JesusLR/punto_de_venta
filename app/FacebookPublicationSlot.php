<?php
namespace App;

use Illuminate\Database\Eloquent\Model;

class FacebookPublicationSlot extends Model
{
    public const MAX_PRODUCTS = 20;
    protected $guarded = [];
    protected $casts = ['enabled' => 'boolean', 'category_ids' => 'array', 'product_ids' => 'array', 'material_ids' => 'array', 'template_ids' => 'array'];

    public function materialIds(): array
    {
        return array_values(array_unique(array_map('intval', $this->material_ids ?? [])));
    }

    public function productIds(): array
    {
        return array_values(array_unique(array_map('intval', $this->product_ids ?? [])));
    }

    public function categoryIds(): array
    {
        // Null supports older callers; [] explicitly means all categories.
        if ($this->category_ids !== null) return array_values(array_unique(array_map('intval', $this->category_ids)));
        return $this->rule === 'category' && $this->category_id ? [(int) $this->category_id] : [];
    }
}
