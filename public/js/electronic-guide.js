(() => {
    'use strict';

    // Both choices stay in the page. No account data, request or stored preferences.
    const plan = document.querySelector('.fe-plan');
    if (plan) {
        const company = plan.querySelector('#fe-company');
        const client = plan.querySelector('#fe-client');
        const prompt = plan.querySelector('.fe-prompt');
        const initialPrompt = prompt.textContent;
        const result = plan.querySelector('.fe-answer');
        const rules = result.querySelectorAll('[data-company],[data-client]');
        const render = () => {
            const ready = Boolean(company.value && client.value);
            prompt.hidden = ready;
            result.hidden = !ready;
            if (!ready) {
                prompt.textContent = company.value ? 'Choisissez maintenant à qui vous facturez.'
                    : client.value ? 'Choisissez maintenant la catégorie de votre entreprise.' : initialPrompt;
                return;
            }
            for (const rule of rules) {
                const {company: sizes, client: clients} = rule.dataset;
                rule.hidden = sizes ? !sizes.split(' ').includes(company.value)
                    : !clients.split(' ').includes(client.value);
            }
        };
        plan.querySelector('.fe-schedule').open = false;
        plan.querySelector('.fe-picker').hidden = false;
        company.addEventListener('change', render);
        client.addEventListener('change', render);
        window.addEventListener('pageshow', render);
        render();
    }

    // Sans JavaScript, les quatre exemples restent lisibles les uns après les autres.
    const tabs = document.querySelector('.fe-tabs');
    if (tabs) {
        const choices = Array.from(tabs.querySelectorAll('[role="tab"]'));
        const stories = choices.map(button => document.getElementById(button.getAttribute('aria-controls')));
        const activate = index => {
            choices.forEach((button, i) => {
                button.setAttribute('aria-selected', String(index === i));
                button.tabIndex = index === i ? 0 : -1;
                stories[i].hidden = index !== i;
            });
        };
        choices.forEach((button, i) => {
            stories[i].setAttribute('role', 'tabpanel');
            stories[i].setAttribute('aria-labelledby', button.id);
            stories[i].tabIndex = 0;
            button.addEventListener('click', () => activate(i));
            button.addEventListener('keydown', event => {
                const last = choices.length - 1;
                const keys = {
                    ArrowLeft: i === 0 ? last : i - 1,
                    ArrowRight: i === last ? 0 : i + 1,
                    Home: 0,
                    End: last,
                };
                if (!Object.hasOwn(keys, event.key)) return;
                event.preventDefault();
                const next = keys[event.key];
                activate(next);
                choices[next].focus();
            });
        });
        // A linked example may be in a hidden panel, including on repeat visits to the same hash.
        const showExample = () => {
            const index = stories.findIndex(story => '#' + story.id === location.hash);
            if (index < 0) return;
            activate(index);
            stories[index].focus({preventScroll:true});
            stories[index].scrollIntoView({block:'start'});
        };
        activate(0);
        tabs.hidden = false;
        window.addEventListener('hashchange', showExample);
        document.querySelectorAll('a[href^="#exemple-"]').forEach(link => {
            link.addEventListener('click', event => {
                if (!event.defaultPrevented && link.hash === location.hash) showExample();
            });
        });
        showExample();
    }

    const checks = document.querySelector('.fe-checks');
    if (checks) {
        const bar = checks.querySelector('progress');
        const status = checks.querySelector('[role="status"]');
        const boxes = Array.from(checks.querySelectorAll('input[type="checkbox"]'));
        bar.max = boxes.length;
        const update = () => {
            const count = boxes.filter(box => box.checked).length;
            bar.value = count;
            status.textContent = 'Points vérifiés · ' + count + '/' + boxes.length;
        };
        update();
        checks.querySelector('.fe-progress').hidden = false;
        checks.addEventListener('change', update);
        window.addEventListener('pageshow', update);
    }
})();
