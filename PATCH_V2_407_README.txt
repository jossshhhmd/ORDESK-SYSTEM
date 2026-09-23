ORDESK PATCH V2 407 - BILLING CARD APPROVAL LIVE NOTIFICATION + SIDEBAR BADGE
Date: 2026-09-23

SCOPE
- Card Approval submission notifications for Billing.
- Live Card Approvals sidebar badge synchronization.

CHANGES
1. A new Branch Card Approval submission is now an ACTIONABLE Billing notification while status is PENDING_ADL_APPROVAL.
2. Billing receives the live notification immediately through the existing ORDESK live notification feed.
3. The live CARD module count now includes pending Card Approvals, so the Billing sidebar Card Approvals badge stays synchronized after live refresh.
4. Notification read-state is separate from workflow queue-state: reading/opening the alert does not clear the Card Approvals pending badge.
5. Once ADL approves/declines the request, it leaves the pending queue and the Billing sidebar count decreases automatically; Billing still receives the ADL decision update.
6. Existing deterministic event identity BILLING_CARD_VISIBILITY is preserved so already-read older pending alerts are not duplicated solely because of this patch.

DATABASE
- No schema change.
- No manual SQL import required.

FILES
- helpers/live_notifications.php
- sidebar.php
- ARCHITECTURE.md
- DESIGN.md
- PRD.md
- RULES.md
