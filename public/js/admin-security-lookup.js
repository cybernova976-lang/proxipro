(() => {
    const form = document.getElementById('security-email-search');
    if (!form) return;

    const quick = document.getElementById('security-quick-lookup');
    const input = form.elements.lookup_email;
    const result = document.getElementById('security-lookup-result');
    const message = result.querySelector('[data-lookup-message]');
    const member = result.querySelector('[data-lookup-member]');
    const profile = result.querySelector('[data-lookup-profile]');
    let active;

    function clearResult() {
        active?.abort();
        member.hidden = true;
        message.textContent = '';
    }

    async function lookup(event) {
        if (event.target === quick && !event.submitter) return;
        event.preventDefault();
        clearResult();
        if (event.target === quick) {
            input.value = event.submitter.value;
            if (form.closest('[role="tabpanel"][hidden]')) {
                location.hash = 'security-lookup';
            }
            document.getElementById('security-lookup').scrollIntoView({block: 'center'});
            result.focus({preventScroll: true});
        }

        const request = new AbortController();
        active = request;
        message.textContent = 'Recherche en cours…';
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: {Accept: 'application/json'},
                signal: request.signal,
                cache: 'no-store',
            });
            if (request.signal.aborted) return;
            if (response.status === 401 || response.status === 419) {
                message.textContent = 'Session expirée. Actualisez la page pour vous reconnecter.';
                return;
            }
            if (response.status === 429) {
                message.textContent = 'Trop de recherches. Réessayez dans une minute.';
                return;
            }
            if (response.status === 422) {
                message.textContent = 'Saisissez une adresse e-mail complète et valide.';
                return;
            }
            if (!response.ok) throw new Error();

            const data = await response.json();
            if (request.signal.aborted) return;
            message.textContent = data.message;
            if (!data.account) return;

            member.querySelector('[data-lookup-name]').textContent = data.account.name;
            member.querySelector('[data-lookup-email]').textContent = data.account.email;
            member.querySelector('[data-lookup-journal]').href = data.account.journal;
            profile.hidden = !data.account.profile;
            if (data.account.profile) profile.href = data.account.profile;
            member.hidden = false;
        } catch (error) {
            if (!request.signal.aborted) message.textContent = 'Recherche indisponible. Veuillez réessayer.';
        }
    }

    input.addEventListener('input', clearResult);
    form.addEventListener('submit', lookup);
    quick.addEventListener('submit', lookup);
})();
