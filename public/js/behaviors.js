/**
 * Comportements déclarés par attributs data-*, en écoute déléguée.
 * Remplacent les attributs onclick/onchange/onerror, interdits par la politique de sécurité du contenu (CSP).
 * Chargé dans le <head>, avant js/live.js : une confirmation refusée bloque aussi l'envoi sans rechargement.
 *
 *  - img[data-fallback]      : image de remplacement si la couverture ne se charge pas
 *  - [data-autosubmit]       : envoie le formulaire dès que la valeur change (tri, quantité, rôle)
 *  - form[data-confirm]      : demande confirmation avant l'envoi
 *  - [data-options-for]      : bloc affiché seulement si un champ [data-options-source] du formulaire le demande
 *                              (liste de valeurs séparées par des virgules : valeur d'un select, ou valeur
 *                              de l'attribut d'une case cochée). Sans JavaScript, tout reste visible.
 */
(function () {
    function refreshOptions(form) {
        var active = [];

        form.querySelectorAll('[data-options-source]').forEach(function (source) {
            if (source.type === 'checkbox') {
                if (source.checked) {
                    active.push(source.dataset.optionsSource);
                }
            } else {
                active.push(source.value);
            }
        });

        form.querySelectorAll('[data-options-for]').forEach(function (block) {
            block.hidden = !block.dataset.optionsFor.split(',').some(function (value) {
                return active.indexOf(value) !== -1;
            });
        });
    }

    function refreshAllOptions() {
        document.querySelectorAll('form').forEach(function (form) {
            if (form.querySelector('[data-options-source]')) {
                refreshOptions(form);
            }
        });
    }

    document.addEventListener('DOMContentLoaded', refreshAllOptions);
    // Zones rechargées sans rechargement de page (js/live.js)
    document.addEventListener('live:updated', refreshAllOptions);

    document.addEventListener('change', function (event) {
        if (event.target.matches && event.target.matches('[data-options-source]') && event.target.form) {
            refreshOptions(event.target.form);
        }
    });

    document.addEventListener('error', function (event) {
        var image = event.target;

        if (image.tagName === 'IMG' && image.dataset.fallback && image.getAttribute('src') !== image.dataset.fallback) {
            image.src = image.dataset.fallback;
        }
    }, true);

    document.addEventListener('change', function (event) {
        var field = event.target.closest ? event.target.closest('[data-autosubmit]') : null;

        if (field && field.form) {
            field.form.requestSubmit();
        }
    });

    document.addEventListener('submit', function (event) {
        var form = event.target.closest('form[data-confirm]');

        if (form && !window.confirm(form.dataset.confirm)) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    });
})();
