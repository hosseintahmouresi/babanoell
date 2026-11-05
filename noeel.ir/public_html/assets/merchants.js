'use strict';

const merchantFilters = document.querySelector('.merchant-filters');
if (merchantFilters) {
    for (const control of merchantFilters.querySelectorAll('select')) {
        control.addEventListener('change', () => merchantFilters.requestSubmit());
    }
}
