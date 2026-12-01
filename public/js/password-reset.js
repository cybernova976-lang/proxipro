/* Mot de passe oublié : libellé du bouton selon le moyen choisi, et compte à rebours avant un nouveau code SMS. */
(function () {
    var submit = document.querySelector('[data-reset-submit]');
    if (submit) {
        var label = submit.querySelector('[data-reset-submit-label]');
        var update = function () {
            var checked = document.querySelector('input[name="channel"]:checked');
            label.textContent = checked && checked.value === 'sms' ? submit.dataset.labelSms : submit.dataset.labelEmail;
        };
        document.querySelectorAll('input[name="channel"]').forEach(function (radio) {
            radio.addEventListener('change', update);
        });
        update();
    }

    var resend = document.querySelector('[data-resend-countdown]');
    if (resend) {
        var seconds = parseInt(resend.dataset.seconds, 10) || 0;
        var wait = resend.querySelector('[data-resend-wait]');
        var timer = resend.querySelector('[data-resend-timer]');
        var end = Date.now() + seconds * 1000;
        var tick = function () {
            var left = Math.max(0, Math.ceil((end - Date.now()) / 1000));
            if (left === 0) {
                resend.disabled = false;
                if (wait) wait.hidden = true;
                return;
            }
            timer.textContent = Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0');
            window.setTimeout(tick, 250);
        };
        if (seconds > 0) tick();
    }
})();
