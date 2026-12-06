{{-- Student voices (homepage only, owner 2026-12-06): shared feedback that the student agreed to share AND the BAKR
     team approved (ContactMessage::publicFeedback), shown as a carousel (scroll-snap track + Previous / Next,
     public/js/bakr-voices.js; without JavaScript the track still scrolls sideways). Styles: public/css/bakr-voices.css.
     $sectionId = the section's id. Nothing is shown when there is no approved feedback. --}}
@php
    $approved = \App\Models\ContactMessage::publicFeedback();
    $total = (clone $approved)->count();
    $feedback = $feedback ?? (clone $approved)->latest('approved_at')->limit(30)->get();
    $average = $average ?? (clone $approved)->whereNotNull('rating')->avg('rating');
    $sectionId = $sectionId ?? 'student-voices';
@endphp
@if ($feedback->isNotEmpty())
<section class="bk-voices" id="{{ $sectionId }}" aria-labelledby="voicesTitle">
    <div class="container">
        <div class="text-center mb-4">
            <span class="bk-msg-kicker">Student voice</span>
            <h2 id="voicesTitle">What students say</h2>
            @if ($average)
                <p class="bk-voices-avg"><strong>{{ number_format($average, 1) }}</strong> average from {{ $total }} shared {{ \Illuminate\Support\Str::plural('review', $total) }}</p>
            @endif
        </div>
        <div class="bk-voices-carousel" data-voices role="region" aria-roledescription="carousel" aria-label="Student reviews">
            <button type="button" class="bk-voices-nav is-prev" data-voices-prev aria-label="Previous reviews" hidden><i class="bi bi-chevron-left" aria-hidden="true"></i></button>
            <div class="bk-voices-grid" data-voices-track tabindex="0">
                @foreach ($feedback as $f)
                    <article class="bk-voice">
                        @if ($f->rating)
                            <div class="bk-voice-stars" role="img" aria-label="{{ $f->rating }} out of 5 stars">
                                @for ($i = 1; $i <= 5; $i++)<i class="bi {{ $i <= $f->rating ? 'bi-star-fill' : 'bi-star' }}" aria-hidden="true"></i>@endfor
                            </div>
                        @endif
                        @if (filled($f->message))<p>{{ $f->message }}</p>@endif
                        <footer>{{ \Illuminate\Support\Str::before($f->name, ' ') }}</footer>
                    </article>
                @endforeach
            </div>
            <button type="button" class="bk-voices-nav is-next" data-voices-next aria-label="Next reviews" hidden><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
        </div>
    </div>
</section>
<script src="{{ asset('js/bakr-voices.js') }}?v={{ filemtime(public_path('js/bakr-voices.js')) }}" defer></script>
@endif
