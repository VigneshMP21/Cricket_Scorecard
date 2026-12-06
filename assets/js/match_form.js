// assets/js/match_form.js
// Filters the Point Table dropdown to show only point tables belonging to the selected tournament.

(function () {
    'use strict';

    window.initMatchTournamentPointTableFilter = function initMatchTournamentPointTableFilter(config) {
        function setup() {
            const tournamentSelect = document.getElementById(config.tournamentSelectId || 'tournamentSelect');
            const pointTableSelect = document.getElementById(config.pointTableSelectId || 'pointTableSelect');
            const hintEl = document.getElementById(config.hintId || 'pointTableFilterHint');
            const pointTables = Array.isArray(config.pointTables) ? config.pointTables : [];

            if (!tournamentSelect || !pointTableSelect) {
                return false;
            }
            if (tournamentSelect.dataset.ptFilterBound === '1') {
                return true;
            }
            tournamentSelect.dataset.ptFilterBound = '1';

            function setHint(text) {
                if (hintEl) {
                    hintEl.textContent = text;
                }
            }

            function appendOption(value, label, isSelected) {
                const option = document.createElement('option');
                option.value = value;
                option.textContent = label;
                if (isSelected) {
                    option.selected = true;
                }
                pointTableSelect.appendChild(option);
            }

            function syncPointTableOptions(preferredId) {
                const selectedTournamentId = String(tournamentSelect.value || '').trim();
                const targetPointTableId = preferredId !== undefined && preferredId !== null
                    ? String(preferredId).trim()
                    : String(pointTableSelect.value || '').trim();

                pointTableSelect.innerHTML = '';

                if (!selectedTournamentId) {
                    appendOption('', 'Select a tournament first', true);
                    pointTableSelect.disabled = true;
                    setHint('Select a tournament to view its point tables.');
                    return;
                }

                const matchingTables = pointTables.filter(function (pt) {
                    return pt.tournament_id !== null && pt.tournament_id !== undefined
                        && String(pt.tournament_id) === selectedTournamentId;
                });

                if (matchingTables.length === 0) {
                    appendOption('', 'No point tables in this tournament', true);
                    pointTableSelect.disabled = true;
                    setHint('No point tables found for this tournament.');
                    return;
                }

                appendOption('', 'None (Optional)', false);
                let matchedPreferred = false;

                matchingTables.forEach(function (pt) {
                    const label = pt.table_type
                        ? pt.table_name + ' (' + pt.table_type + ')'
                        : pt.table_name;
                    const ptIdStr = String(pt.id);
                    const isSelected = targetPointTableId !== '' && ptIdStr === targetPointTableId;
                    if (isSelected) {
                        matchedPreferred = true;
                    }
                    appendOption(ptIdStr, label, isSelected);
                });

                pointTableSelect.disabled = false;
                if (!matchedPreferred) {
                    pointTableSelect.value = '';
                }

                const countLabel = matchingTables.length === 1 ? 'table' : 'tables';
                setHint('Showing ' + matchingTables.length + ' point ' + countLabel + ' for this tournament.');
            }

            syncPointTableOptions(config.initialPointTableId || '');

            tournamentSelect.addEventListener('change', function () {
                syncPointTableOptions('');
            });

            return true;
        }

        if (!setup() && document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', setup, { once: true });
        }
    };
})();
