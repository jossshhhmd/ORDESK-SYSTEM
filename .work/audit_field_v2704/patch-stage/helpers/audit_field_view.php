<?php /* V2.704: included only after the Calendar page's effective-role authorization. */ ?>
<!-- patch-v2.704 -->
<section class="af-app" id="afApp" data-schedule="<?php echo max(0,(int)($_GET['assignment'] ?? 0)); ?>">
    <header class="af-heading"><div><p class="af-eyebrow">AUDIT FIELD OPERATIONS</p><h1>My Audit Schedule</h1><p>Your assignments and individual field progress.</p></div>
        <button class="btn" type="button" data-af-refresh>Refresh schedules</button></header>
    <p class="af-notice">Field activity and report progress are separate. Count Completed does not close the report. Times shown in Asia/Manila.</p>
    <div data-af-message role="status" aria-live="polite"></div>
    <div data-af-list aria-busy="true"><p>Loading your assignments…</p></div>
    <section data-af-detail hidden tabindex="-1" aria-label="Assignment details"></section>
    <?php if (af_coordinator()): ?>
    <details class="af-diagnostics"><summary>Account mapping attention</summary><div data-af-diagnostics>Loading account checks…</div>
        <a class="btn" href="<?php echo ordesk_is_admin()?'users.php':'audit_team.php'; ?>">Review account links</a></details>
    <?php endif; ?>
</section>
