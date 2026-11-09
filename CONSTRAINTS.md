# CONSTRAINTS.md (ORDESK / monitoring_system)

Quality bar, taken only from the project CLAUDE.md. No new thresholds invented.
Never weaken any item below (skip/delete a test, add a suppression, lower a check) to make a change pass.

| Constraint | Check |
|---|---|
| PHP syntax valid | `php -l <each changed PHP file>` before handing work back |
| Tests/checks not weakened | No skipped or deleted tests, no suppressions added |
| English-only UI | All user-visible text English |
| No unapproved risky action | No commit, push, deploy, delete, schema, permission or payment change without John's approval |
| Small and direct | Small fixes stay in main session; no automatic multi-agent pipeline |

Exceptions: none. Add a row with owner and expiry if one is ever needed.
