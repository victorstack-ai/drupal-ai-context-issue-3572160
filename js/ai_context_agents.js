/**
 * @file
 * Client-side filtering for the AI Context agents table.
 */

(function (Drupal, once) {
  'use strict';

  Drupal.behaviors.aiContextAgentsFilter = {
    attach: function (context) {
      once('ai-context-agents-filter', '.ai-context-agents-overview-form', context).forEach((agentsOverviewForm) => {
        const searchInput = agentsOverviewForm.querySelector('#ai-context-agents-search');
        const table = agentsOverviewForm.querySelector('#ai-context-agents-table');

        if (!searchInput || !table) {
          return;
        }

        searchInput.addEventListener('input', function () {
          const searchTerm = this.value.toLowerCase().trim();
          const rows = table.querySelectorAll('tbody tr');

          rows.forEach(function (row) {
            const agentName = row.dataset.agentName || '';
            const agentDescription = row.dataset.agentDescription || '';
            const searchable = (agentName + ' ' + agentDescription).toLowerCase();

            if (searchTerm === '' || searchable.includes(searchTerm)) {
              row.style.display = '';
            } else {
              row.style.display = 'none';
            }
          });
        });
      })
    }
  };

})(Drupal, once);
