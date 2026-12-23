@extends('public.layout')

@section('title', 'Gallery · ' . $siteSettings['site_name'])
@section('meta_description', 'Photos from around ' . $siteSettings['site_name'])

@php
    $categories = $photos->pluck('category')->filter()->unique()->values();
@endphp

@section('content')

<x-public.page-hero
    eyebrow="Gallery"
    :title="'Life at ' . $siteSettings['site_name'] . '.'"
/>

<section class="home-section">
    <div class="site-container">
        @if ($photos->count() > 0)
        @if ($categories->count() > 1)
        <div class="gallery-filters" id="galleryFilters" role="group" aria-label="Filter photos by category">
            <button type="button" class="gallery-filter is-active" data-filter="all" aria-pressed="true">All <span>{{ $photos->count() }}</span></button>
            @foreach ($categories as $category)
            <button type="button" class="gallery-filter" data-filter="{{ $category }}" aria-pressed="false">{{ $category }} <span>{{ $photos->where('category', $category)->count() }}</span></button>
            @endforeach
        </div>
        @endif

        <div class="gallery-grid" id="galleryGrid">
            @foreach ($photos as $photo)
            <a href="{{ asset($photo->image) }}" class="item" data-caption="{{ $photo->caption }}" data-category="{{ $photo->category }}" aria-label="Enlarge {{ $photo->caption ?: 'photo ' . $loop->iteration }}">
                <img src="{{ asset($photo->image) }}" alt="{{ $photo->caption }}" loading="lazy">
                @if ($photo->caption || $photo->category)
                <span class="caption">
                    @if ($photo->category)<em>{{ $photo->category }}</em>@endif
                    {{ $photo->caption }}
                </span>
                @endif
            </a>
            @endforeach
        </div>
        <p class="page-empty" id="galleryEmpty" hidden>No photos in this category yet.</p>
        @else
        <p class="page-empty">Photos will be added here soon.</p>
        @endif
    </div>
</section>

@if ($photos->count() > 0)
<dialog class="lightbox" id="galleryLightbox" aria-label="Photo viewer">
    <div class="lightbox-bar">
        <span class="lightbox-counter" data-lightbox-counter aria-live="polite"></span>
        <div class="lightbox-tools">
            <button type="button" data-lightbox="play" aria-label="Start slideshow"><i class="bi bi-play-fill"></i></button>
            <button type="button" data-lightbox="zoom" aria-label="Zoom in"><i class="bi bi-zoom-in"></i></button>
            <button type="button" data-lightbox="close" aria-label="Close"><i class="bi bi-x-lg"></i></button>
        </div>
    </div>
    <div class="lightbox-stage">
        <button type="button" class="lightbox-nav prev" data-lightbox="prev" aria-label="Previous photo"><i class="bi bi-chevron-left"></i></button>
        <figure>
            <img src="" alt="">
            <figcaption></figcaption>
        </figure>
        <button type="button" class="lightbox-nav next" data-lightbox="next" aria-label="Next photo"><i class="bi bi-chevron-right"></i></button>
    </div>
    <div class="lightbox-strip" data-lightbox-strip></div>
</dialog>
@endif

@endsection

@push('scripts')
<script>
    (function () {
        const grid = document.getElementById('galleryGrid');
        const lightbox = document.getElementById('galleryLightbox');
        if (!grid || !lightbox || typeof lightbox.showModal !== 'function') {
            return;
        }

        const allItems = Array.from(grid.querySelectorAll('.item'));
        const filters = document.getElementById('galleryFilters');
        const emptyNote = document.getElementById('galleryEmpty');
        const image = lightbox.querySelector('figure img');
        const caption = lightbox.querySelector('figcaption');
        const counter = lightbox.querySelector('[data-lightbox-counter]');
        const strip = lightbox.querySelector('[data-lightbox-strip]');
        const playButton = lightbox.querySelector('[data-lightbox="play"]');
        const zoomButton = lightbox.querySelector('[data-lightbox="zoom"]');
        const stage = lightbox.querySelector('.lightbox-stage');
        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        let visible = allItems.slice();
        let current = 0;
        let timer = null;

        function applyFilter(name) {
            visible = allItems.filter(function (item) {
                const match = name === 'all' || item.dataset.category === name;
                item.hidden = !match;
                return match;
            });
            emptyNote.hidden = visible.length > 0;
        }

        if (filters) {
            filters.addEventListener('click', function (event) {
                const button = event.target.closest('.gallery-filter');
                if (!button) { return; }
                filters.querySelectorAll('.gallery-filter').forEach(function (other) {
                    const active = other === button;
                    other.classList.toggle('is-active', active);
                    other.setAttribute('aria-pressed', active ? 'true' : 'false');
                });
                applyFilter(button.dataset.filter);
            });
        }

        function buildStrip() {
            strip.replaceChildren();
            visible.forEach(function (item, index) {
                const thumb = document.createElement('button');
                thumb.type = 'button';
                thumb.className = 'lightbox-thumb';
                thumb.setAttribute('aria-label', 'Show photo ' + (index + 1));
                const img = document.createElement('img');
                img.src = item.getAttribute('href');
                img.alt = '';
                thumb.appendChild(img);
                thumb.addEventListener('click', function () { show(index); });
                strip.appendChild(thumb);
            });
            strip.hidden = visible.length < 2;
        }

        function setZoom(on) {
            lightbox.classList.toggle('is-zoomed', on);
            zoomButton.setAttribute('aria-label', on ? 'Zoom out' : 'Zoom in');
            zoomButton.querySelector('i').className = on ? 'bi bi-zoom-out' : 'bi bi-zoom-in';
        }

        function show(index) {
            current = (index + visible.length) % visible.length;
            const item = visible[current];
            setZoom(false);
            image.src = item.getAttribute('href');
            image.alt = item.dataset.caption || '';
            caption.textContent = item.dataset.caption || '';
            caption.hidden = !item.dataset.caption;
            counter.textContent = (current + 1) + ' / ' + visible.length;
            strip.querySelectorAll('.lightbox-thumb').forEach(function (thumb, i) {
                const active = i === current;
                thumb.classList.toggle('is-active', active);
                if (active) { thumb.scrollIntoView({ block: 'nearest', inline: 'center', behavior: reduceMotion ? 'auto' : 'smooth' }); }
            });
            lightbox.querySelectorAll('.lightbox-nav').forEach(function (button) { button.hidden = visible.length < 2; });
            playButton.hidden = visible.length < 2;
        }

        function advanceWithFade() {
            if (reduceMotion || typeof image.animate !== 'function') {
                show(current + 1);
                return;
            }
            const out = image.animate([{ opacity: 1, transform: 'scale(1)' }, { opacity: 0, transform: 'scale(.97)' }], { duration: 300, easing: 'ease-in', fill: 'forwards' });
            out.onfinish = function () {
                const next = visible[(current + 1) % visible.length];
                const preload = new Image();
                const reveal = function () {
                    show(current + 1);
                    out.cancel();
                    image.animate([{ opacity: 0, transform: 'scale(1.03)' }, { opacity: 1, transform: 'scale(1)' }], { duration: 450, easing: 'ease-out' });
                };
                preload.onload = reveal;
                preload.onerror = reveal;
                preload.src = next.getAttribute('href');
            };
        }

        function stopSlideshow() {
            clearInterval(timer);
            timer = null;
            playButton.setAttribute('aria-label', 'Start slideshow');
            playButton.querySelector('i').className = 'bi bi-play-fill';
        }

        function toggleSlideshow() {
            if (timer) { stopSlideshow(); return; }
            timer = setInterval(function () { advanceWithFade(); }, 4000);
            playButton.setAttribute('aria-label', 'Pause slideshow');
            playButton.querySelector('i').className = 'bi bi-pause-fill';
        }

        allItems.forEach(function (item) {
            item.addEventListener('click', function (event) {
                event.preventDefault();
                buildStrip();
                show(visible.indexOf(item));
                lightbox.showModal();
            });
        });

        lightbox.addEventListener('click', function (event) {
            const action = event.target.closest('[data-lightbox]');
            if (action) {
                const name = action.dataset.lightbox;
                if (name === 'close') { lightbox.close(); }
                if (name === 'prev') { show(current - 1); }
                if (name === 'next') { show(current + 1); }
                if (name === 'play') { toggleSlideshow(); }
                if (name === 'zoom') { setZoom(!lightbox.classList.contains('is-zoomed')); }
                return;
            }
            if (event.target === image) {
                setZoom(!lightbox.classList.contains('is-zoomed'));
                return;
            }
            if (event.target === lightbox || event.target === stage) {
                lightbox.close();
            }
        });

        lightbox.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowLeft') { show(current - 1); }
            if (event.key === 'ArrowRight') { show(current + 1); }
            if (event.key === ' ' && event.target === lightbox) { event.preventDefault(); toggleSlideshow(); }
        });

        lightbox.addEventListener('close', stopSlideshow);

        let swipeStart = null;
        stage.addEventListener('pointerdown', function (event) { swipeStart = event.clientX; });
        stage.addEventListener('pointerup', function (event) {
            if (swipeStart === null || lightbox.classList.contains('is-zoomed')) { swipeStart = null; return; }
            const distance = event.clientX - swipeStart;
            swipeStart = null;
            if (Math.abs(distance) > 50) { show(current + (distance < 0 ? 1 : -1)); }
        });
        stage.addEventListener('pointercancel', function () { swipeStart = null; });
    })();
</script>
@endpush
