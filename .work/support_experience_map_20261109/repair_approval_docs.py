from pathlib import Path
import difflib

root = Path(__file__).resolve().parents[2]
backup = root / '_codex_backups/Docs_Support_Experience_Tasks_20261109'
changes = {
    'CAPABILITY-MAP-support-experience.md': (
        'tasks/support-experience/plan.md DRAFT awaiting Plan approval.',
        'tasks/support-experience/plan.md APPROVED by John ("approve bro"); tasks/support-experience/todo.md DRAFT awaiting final Tasks/GO PATCH.'),
    **{name: (
        'Technical Plan DRAFT awaiting approval.',
        'Technical Plan APPROVED; final tasks/support-experience/todo.md DRAFT awaiting Tasks/GO PATCH.')
        for name in ('SPEC-support-calendar-experience.md', 'SPEC-support-intake-experience.md', 'SPEC-support-progress-gantt.md')},
}
for name, (old, new) in changes.items():
    original = (backup / name).read_bytes()
    assert original.count(old.encode()) == 1, name
    expected = original.replace(old.encode(), new.encode(), 1)
    target = root / name
    target.write_bytes(expected)
    assert target.read_bytes() == expected
    diff = list(difflib.unified_diff(original.decode().splitlines(), expected.decode().splitlines()))
    assert sum(line.startswith('-') and not line.startswith('---') for line in diff) == 1, name
    assert sum(line.startswith('+') and not line.startswith('+++') for line in diff) == 1, name
    assert original.count(b'\r\n') == expected.count(b'\r\n'), name
    print('PASS: restored backup + one approval-line change:', name)

# Check the multi-replacement Plan independently against its original backup.
plan_name = 'tasks/support-experience/plan.md'
original = (backup / plan_name).read_bytes()
expected = original
for old, new in (
    ('Status: DRAFT awaiting Plan approval.', 'Status: APPROVED by John on 9 November 2026 ("approve bro"). Final Tasks/GO PATCH pending.'),
    ('Final checklist target after Plan approval:', 'Final checklist target (DRAFT; Tasks/GO PATCH pending):'),
    ('Approve this technical Plan, including frappe-gantt 1.2.2 dependency and the exact file/package scope. Then draft tasks/support-experience/todo.md for final Tasks/GO PATCH approval.', 'John approved this technical Plan, including frappe-gantt 1.2.2 dependency and the exact file/package scope. Final tasks/support-experience/todo.md is DRAFT awaiting Tasks/GO PATCH approval.'),
):
    assert expected.count(old.encode()) == 1
    expected = expected.replace(old.encode(), new.encode(), 1)
assert (root / plan_name).read_bytes() == expected, 'Unexpected Plan content changes'
print('PASS: Plan exact approved-status replacements; all original line endings preserved.')
