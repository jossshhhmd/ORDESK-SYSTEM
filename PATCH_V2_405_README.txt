ORDESK PATCH V2 405 — CARD APPROVAL LIST-ONLY MONITORING + DEDICATED DETAILS PAGE

Scope
- ADL and Billing Card Approval monitoring no longer use the left-list/right-details split workspace.
- Monitoring is now a single full-width searchable request frame.
- Clicking any ticket opens card_ticket_view.php as a dedicated details UI.
- Dedicated ticket view contains request details, attachment, ADL decision controls, Billing comments, legacy completion controls when applicable, and activity history.
- Back to Monitoring returns to the originating tab.
- Shared Card Approval styling moved to assets/card_ticketing.css.

Workflow / Database
- No workflow change.
- No database migration.
- Existing ADL approvals, Billing comments, audit logs, legacy records, and role permissions are preserved.

Files
- card_ticketing.php
- card_ticket_view.php (new)
- assets/card_ticketing.css (new shared stylesheet)
- ARCHITECTURE.md
- DESIGN.md
- PRD.md
- RULES.md
- SCHEMA.md
