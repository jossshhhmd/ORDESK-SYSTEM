/* V2.689: Position and Job Assignment are independent of system permissions. */
(() => {
    'use strict';
    const jobsNode = document.getElementById('personnelJobs');
    if (jobsNode) {
        const jobs = JSON.parse(jobsNode.textContent), position = document.querySelector('[name="position"]'), assignment = document.querySelector('[name="job_assignment"]');
        const sync = () => { [...assignment.options].forEach(o => { o.hidden = !!o.value && jobs[o.value]?.position !== position.value; o.disabled = o.hidden; }); if (assignment.selectedOptions[0]?.disabled) assignment.value = ''; };
        position.addEventListener('change', sync); sync();
    }
})();
