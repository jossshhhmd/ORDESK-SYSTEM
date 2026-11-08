from pathlib import Path
import shutil

root = Path.cwd()
backup = root / '_codex_backups/General_Audit_Calendar_Per_Person_Remarks_20261108'
backup.mkdir(parents=True, exist_ok=True)
spec = root / 'SPEC-general-audit-calendar.md'
shutil.copy2(spec, backup / spec.name)
raw = spec.read_bytes()
eol = '\r\n' if b'\r\n' in raw else '\n'
text = raw.decode('utf-8').replace('\r\n', '\n')
changes = {
    'Whether work instructions are shared across the selected team or entered separately per person remains an explicit decision; no historical rows are backfilled.': 'John confirmed a separate required remarks field for each selected person, for both H.O. and on-site assignments; no historical rows are backfilled.',
    'Select active Audit personnel and enter specific work remarks.': 'Select active Audit personnel and enter separate required work remarks for each selected person.',
    'Required for every new H.O. and on-site assignment; whitespace-only input fails on client and server. Persist the specific work instructions and show them in authorized own-calendar event details, not only the coordinator view. Shared versus per-person remarks needs confirmation; existing blank historical records stay readable.': 'Required separately for every selected person in each new H.O. and on-site assignment; whitespace-only remarks for any selected person fail on client and server. Persist each instruction against the explicit employee ID and assignment, and show that person\'s saved instructions in their own calendar details. Reject remarks for unselected employee IDs. Validate and save the whole selection atomically, including retry comparison, so one missing instruction cannot cause partial creation. The coordinator can review the complete personnel/instruction list under existing access. Existing blank historical records stay readable. Independent fields do not require artificially unique text.',
    'personnel checkboxes/duties → remarks → review/save.': 'personnel checkboxes/duties → required remarks per selected person → review/save. Deselecting a person removes their remarks from the submitted selection; changing selection must never attach one person\'s draft remarks to another employee ID.',
    'Backend: validate the new inputs': 'Backend: persist per-person remarks against stable assignment/employee IDs and project the matching instructions into each own calendar; inspect storage compatibility in Plan and request explicit approval if an additive migration is needed. Do not concatenate private instructions into a shared remarks field. Validate the new inputs',
    'Invalid section/person/conflict or blank remarks rejects without partial data.': 'Invalid section/person/conflict or blank remarks for any selected person rejects without partial data; verify two people with different instructions each receive the matching saved remarks and altered-remarks retries are rejected.',
    'reject zero/four unique personnel and blank remarks,': 'reject zero/four unique personnel, blank per-person remarks and injected remarks for unselected IDs,',
    '- Remarks: required, persisted and reflected as specific work instructions in personal-calendar details.': '- Remarks: John confirmed separate required work instructions per selected person, persisted against that person\'s assignment and reflected in their own calendar details (H.O. and on-site).',
    '## Remaining clarification and approval\n1. Are remarks one shared instruction for the selected team, or a separate required instruction for each person? This affects storage and personal-calendar privacy/presentation and must be resolved before implementation planning.': '## Clarification resolved and approval\n1. John confirmed on 8 November: remarks are different per person. No remaining question about shared versus individual instructions.',
    'Next gate: John answers the questions and approves/revises this specification. Stop before Plan.': 'Next gate: John approves/revises this updated specification. Clarification is not final approval; stop before Plan.'
}
for old, new in changes.items():
    assert text.count(old) == 1, old
    text = text.replace(old, new)
spec.write_bytes(text.replace('\n', eol).encode('utf-8'))
assert 'needs confirmation' not in text
assert 'shared across the selected team' not in text
print('Spec updated; per-person remarks consistency checks passed.')
