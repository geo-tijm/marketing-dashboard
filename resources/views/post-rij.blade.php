@php
  $eerste = $post->media->firstWhere('soort', 'afbeelding');
  $video = $post->media->firstWhere('soort', 'video');
@endphp
<a href="/posts/{{ $post->id }}" class="post-rij kaart">
  <span class="duim">
    @if ($eerste)<img src="/media/{{ $eerste->id }}" alt="">
    @elseif ($video)<video src="/media/{{ $video->id }}#t=6" muted preload="metadata"></video><span class="duim-video">Video</span>
    @else<span class="duim-leeg">Tekst</span>@endif
  </span>
  <span class="post-rij-tekst">
    <span class="post-rij-meta">
      @if ($post->werkItem?->project)<span class="label">{{ $post->werkItem->project }}</span>@endif
      @if ($post->status === 'gepland' && $post->gepland_op)<span class="status status-gepland">{{ $post->geplandLokaal()->translatedFormat('D j M H:i') }}</span>
      @else{{ $post->created_at->translatedFormat('j M') }}@endif
      @if ($post->media->count() > 1) · carrousel @endif
      @if ($post->notitie) · <span class="let-op">even nakijken</span> @endif
    </span>
    <strong>{{ $post->haak ?: \Illuminate\Support\Str::limit($post->tekst, 90) }}</strong>
    <span class="post-rij-voorbeeld">{{ \Illuminate\Support\Str::limit(trim(\Illuminate\Support\Str::after($post->tekst, $post->haak ?? '')), 140) }}</span>
  </span>
</a>
