(() => {
    'use strict';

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
        activate(0);
        tabs.hidden = false;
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
