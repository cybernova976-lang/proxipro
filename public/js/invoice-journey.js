(() => {
    const dialog = document.getElementById('ij-tour');
    if (!dialog?.showModal) return;

    const start = document.querySelector('[aria-controls="ij-tour"]');
    const slides = Array.from(dialog.querySelector('.ij-slides').children);
    const previous = dialog.querySelector('[data-prev]');
    const next = dialog.querySelector('[data-next]');
    let index = 0;

    function show(step) {
        index = step;
        slides.forEach((slide, i) => { slide.hidden = i !== index; });
        previous.disabled = index === 0;
        next.textContent = index === slides.length - 1 ? 'Terminer' : 'Suivant →';
        dialog.scrollTop = 0;
    }

    start.addEventListener('click', () => {
        show(0);
        dialog.showModal();
    });
    next.addEventListener('click', () => {
        if (index === slides.length - 1) dialog.close();
        else show(index + 1);
    });
    previous.addEventListener('click', () => {
        show(index - 1);
        if (previous.disabled) next.focus({preventScroll:true});
    });
    dialog.querySelector('[data-close]').addEventListener('click', () => dialog.close());
    start.hidden = false;
})();
