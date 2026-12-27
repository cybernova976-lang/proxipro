document.querySelectorAll('.pk-press [data-copy]').forEach(button => {
    const article = button.closest('article');
    const text = article.querySelector('textarea');
    const status = article.querySelector('[role=status]');
    button.hidden = false;
    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(text.value);
            text.hidden = true;
            status.textContent = 'Texte et lien copiés.';
        } catch {
            text.hidden = false;
            text.select();
            status.textContent = 'Utilisez la commande Copier sur le texte sélectionné.';
        }
    });
});
