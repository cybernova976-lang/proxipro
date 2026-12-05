/*
 * Administration : prépare chaque tableau pour l'affichage en fiches sur téléphone
 * (voir public/css/admin-mobile.css). Sur ordinateur, rien ne change à l'écran.
 */
(function () {
    'use strict';

    function headerLabels(table) {
        var row = table.querySelector('thead tr:last-child');
        if (!row) return [];
        var labels = [];
        Array.prototype.forEach.call(row.children, function (cell) {
            var text = (cell.textContent || '').replace(/\s+/g, ' ').trim();
            var span = Math.max(1, parseInt(cell.getAttribute('colspan') || '1', 10));
            for (var i = 0; i < span; i++) labels.push(text);
        });
        return labels;
    }

    function showActionLabelsOnMobile(cell) {
        Array.prototype.forEach.call(cell.querySelectorAll('a.btn, button.btn'), function (button) {
            var label = button.getAttribute('aria-label') || button.getAttribute('title');
            if (!label || button.textContent.trim()) return;

            var text = document.createElement('span');
            text.className = 'adm-mobile-action-label';
            text.textContent = label;
            button.appendChild(text);
        });
    }

    function prepare(table) {
        var labels = headerLabels(table);
        if (!labels.length) return;
        table.classList.add('adm-stack');
        Array.prototype.forEach.call(table.tBodies, function (body) {
            Array.prototype.forEach.call(body.rows, function (row) {
                var column = 0;
                Array.prototype.forEach.call(row.cells, function (cell) {
                    var span = Math.max(1, parseInt(cell.getAttribute('colspan') || '1', 10));
                    var label = labels[column] || '';
                    column += span;
                    if (span > 1) return;
                    var text = (cell.textContent || '').replace(/\s+/g, ' ').trim();
                    var controls = cell.querySelector('a.btn, button, form, .btn-group, .dropdown');
                    var hasMedia = cell.querySelector('img, svg, .badge, i');
                    if (!text && !controls && !hasMedia) { cell.classList.add('adm-stack__empty'); return; }
                    if (label && !/^(actions?|#)$/i.test(label)) cell.setAttribute('data-label', label);
                    if (controls && /^actions?$/i.test(label || 'actions')) {
                        cell.classList.add('adm-stack__actions');
                        showActionLabelsOnMobile(cell);
                        return;
                    }
                    // Valeur courte (identifiant, date, montant, statut) : deux par ligne.
                    if (!controls && text.length <= 16 && !cell.querySelector('.progress, input, select, textarea')) cell.classList.add('adm-stack__short');
                });
            });
        });
    }

    function run() {
        Array.prototype.forEach.call(document.querySelectorAll('.main-content table'), function (table) {
            if (table.closest('.modal') || table.hasAttribute('data-no-stack')) return;
            prepare(table);
        });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run);
    else run();
})();
