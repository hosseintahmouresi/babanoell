'use strict';

for (const gallery of document.querySelectorAll('.home-slides')) {
    const slides = Array.from(gallery.querySelectorAll('.home-slide'));
    const previous = gallery.querySelector('.home-slide-previous');
    const next = gallery.querySelector('.home-slide-next');
    if (slides.length < 2 || !previous || !next) continue;

    let current = 0;
    function show(offset) {
        slides[current].hidden = true;
        current = (current + offset + slides.length) % slides.length;
        slides[current].hidden = false;
    }

    previous.hidden = next.hidden = false;
    previous.addEventListener('click', () => show(-1));
    next.addEventListener('click', () => show(1));
    gallery.addEventListener('keydown', event => {
        if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
            event.preventDefault();
            show(event.key === 'ArrowLeft' ? 1 : -1);
        }
    });
}
