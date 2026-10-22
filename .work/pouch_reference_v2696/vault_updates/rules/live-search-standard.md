---
tags: [rules, search, ux, universal]
updated: 2026-10-22
status: owner-requested-standard
---
# ORDESK live search standard

Owner request, 22 October 2026: type-to-search like Google; typing `12` shows matching references without clicking Apply. This interaction is the standard for future new or revised search bars. Roll out only within each authorized patch scope; this note does not authorize changing every existing module.

## Interaction and appearance
- Place the primary search visibly above the relevant list, outside collapsed advanced filters. Use established ORDESK typography, spacing and responsive controls, an associated English label, a short example placeholder, and a clear control.
- Search automatically after approximately 300 ms without requiring Apply or Enter. Allow a one-character query; no arbitrary minimum length. Enter may search immediately without triggering a business action. Respect IME composition.
- Match literal, case-insensitive substrings; trim surrounding whitespace and preserve stored reference text, punctuation and leading zeros. Reference search accepts the numeric portion and optional `REF`/`REF#` prefix. SQL wildcard characters must not silently become wildcard commands.
- Clear removes the search term immediately and restores the current list under its other active filters. A separate existing Reset All action may retain its established meaning.
- Keep input focus/caret, selected tab, branch group, filter values, sorting and relevant URL state. Reset pagination to page 1 only when applicable. Keep the user typing without a full-page jump.
- Update the result list and its associated filtered count/empty state coherently. Display concise English loading, no-match and retryable error states when needed; preserve the query and last valid state on failure. Cancel or ignore stale responses.
- Retain keyboard access, a visible focus indicator and an accessible result announcement without moving focus. Check desktop and smaller-screen spacing, clipping, labels and actions when visual verification is authorized.

## Data and access contract
- Search the complete authorized dataset for the active view, before pagination; do not search only currently rendered rows when other records exist.
- Keep all existing module permissions and effective-user/acting-user boundaries on the server. Search must not expose hidden records or cross-scope counts.
- Preserve existing search fields unless explicitly replaced. Keep other filters combined with search using their existing semantics.
- A related-item match returns its parent record once. A pouch reference match returns the pouch; opening details keeps all contents visible.
- Use bounded, batched, read-only lookups; avoid new per-row queries, reconciliation or writes while searching. Preserve historical snapshot precedence and existing canonical content semantics. Reuse suitable shared patterns without forcing a systemwide refactor.
- Search does not change workflow statuses, calculations, inventory, notifications, audit history or schema unless separately authorized.

## First adoption
[[plans/2026-10-22-stock-control-pouch-reference-search]] and [[prompts/CODEX-STOCK-CONTROL-POUCH-REFERENCE-SEARCH]]. V2.696 is applied locally and packaged; static/syntax/package verification only. Application/browser/live checks are unrun and hosting deployment awaits owner confirmation. This remains the reference for future authorized search patches. Branch/PMMD/other-role screens are outside this rollout.
