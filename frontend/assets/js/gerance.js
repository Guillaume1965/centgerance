/**
 * JavaScript du plugin Gérance.
 *
 * htmx est déjà chargé depuis le CDN dans le layout.
 * Ce fichier contient les utilitaires complémentaires.
 */

(function() {
    'use strict';

    // Confirmation avant action destructive
    document.addEventListener('click', function(e) {
        const el = e.target.closest('[data-confirm]');
        if (el) {
            const msg = el.getAttribute('data-confirm') || 'Confirmer ?';
            if (!window.confirm(msg)) {
                e.preventDefault();
                e.stopPropagation();
            }
        }
    });

    // Formatage automatique des montants CHF
    function formatCHF(value) {
        if (typeof value !== 'number') value = parseFloat(value);
        if (isNaN(value)) return '';
        return value.toLocaleString('de-CH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }
    window.gerance = window.gerance || {};
    window.gerance.formatCHF = formatCHF;

    // Initialisation au chargement
    document.addEventListener('DOMContentLoaded', function() {
        // Hook pour future logique d'initialisation
        console.log('[gerance] interface chargée');
    });

})();
