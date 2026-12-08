<?php
namespace App;

use Illuminate\Database\Eloquent\Model;

class FacebookPublication extends Model
{
    protected $guarded = [];
    protected $casts = ['attempted_at' => 'datetime', 'published_at' => 'datetime', 'expires_at' => 'datetime', 'user_id' => 'integer', 'selection_ids'=>'array', 'replacement_selection'=>'array', 'parent_publication_id'=>'integer'];

    public const LABELS = [
        'preparing' => 'Preparando video',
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
    public function video() { return $this->hasOne(FacebookVideo::class,'publication_id'); }

    public function deliveries()
    {
        return $this->hasMany(self::class,'parent_publication_id')->orderBy('id');
    }

    public function destinationLabel(): string
    {
        if ($this->destination === 'reel') return 'Reel';
        return $this->destination === 'story' ? 'Historia' : 'Publicación';
    }

    public function reviewAvailableAt()
    {
        return $this->attempted_at ? $this->attempted_at->copy()->addMinutes($this->reviewWaitMinutes()) : null;
    }

    public function reviewWaitMinutes(): int
    {
        if ($this->destination === 'reel') return 20;
        $rootId=$this->parent_publication_id ?: $this->id;
        $group=static::where('parent_publication_id',$rootId)->orWhere('id',$rootId)->withCount('items')->get();
        if ($group->count()>1) {
            $requests=$group->sum(function ($row) { return $row->destination === 'story' ? 2 : max(1,$row->items_count)+1; });
            return max(2,(int)ceil($requests*30/60)+2);
        }
        $count = $this->items()->count();
        // Each upload and the final post can take 30 seconds; allow two minutes of margin.
        return $count > 1 ? max(8, (int) ceil(($count + 1) * 30 / 60) + 2) : 2;
    }
}
