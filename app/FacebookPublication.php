<?php
namespace App;

use Illuminate\Database\Eloquent\Model;

class FacebookPublication extends Model
{
    protected $guarded = [];
    protected $casts = ['attempted_at' => 'datetime', 'published_at' => 'datetime', 'expires_at' => 'datetime', 'user_id' => 'integer'];

    public const LABELS = [
        'draft' => 'Vista previa', 'skipped' => 'Omitida', 'uncertain' => 'Incierta · revisar',
        'published' => 'Publicada', 'failed' => 'Rechazada', 'simulated' => 'Simulada',
        'not_published' => 'Revisada · no publicada',
    ];

    public static function hasFirstManual(): bool
    {
        return static::where('origin', 'manual')->where('status', 'published')
            ->where('page_id', (string) config('facebook_publications.page_id'))->exists();
    }

    public function items()
    {
        return $this->hasMany(FacebookPublicationItem::class)->orderBy('id');
    }

    public function reviewAvailableAt()
    {
        return $this->attempted_at ? $this->attempted_at->copy()->addMinutes($this->reviewWaitMinutes()) : null;
    }

    public function reviewWaitMinutes(): int
    {
        $count = $this->items()->count();
        // Each upload and the final post can take 30 seconds; allow two minutes of margin.
        return $count > 1 ? max(8, (int) ceil(($count + 1) * 30 / 60) + 2) : 2;
    }
}
