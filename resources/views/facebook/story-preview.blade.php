@php($stories = collect([$preview])->merge($preview->deliveries)->where('destination','story'))
@if($stories->isNotEmpty())
<section class="fb-panel fb-story-preview">
    <div class="fb-section-heading"><div><span class="fb-step">HISTORIAS DE FACEBOOK</span><h2>{{ $stories->count() }} historia(s) independientes</h2><p>Esta es la imagen que se enviará. El texto principal de la publicación no se añade a las historias.</p></div><span class="fb-section-icon"><i class="fas fa-mobile-alt" aria-hidden="true"></i></span></div>
    <div class="row">
        @foreach($stories as $story)
        <div class="col-sm-6 col-lg-4 mb-4"><article class="fb-story-card">
            @if($story->story_asset)<img src="{{ route('facebook.preview.photo',$story->id) }}" alt="Historia de {{ $story->product_name }}" loading="lazy">@endif
            <div class="p-3"><strong>{{ $story->product_name }}</strong><p class="mt-2 mb-1"><span class="fb-badge fb-status-{{ $story->status }}">{{ \App\FacebookPublication::LABELS[$story->status] ?? $story->status }}</span></p>
            @if($story->facebook_id)<p class="small mb-1">ID de historia: {{ $story->facebook_id }}</p>@endif
            @if($story->reason)<p class="small text-muted mb-0">{{ $story->reason }}</p>@endif</div>
        </article></div>
        @endforeach
    </div>
</section>
@endif
