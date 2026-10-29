const fs = require('fs');
const path = require('path');
const crypto = require('crypto');
const assert = require('assert/strict');
const vault = 'C:/Users/John Joshua/Desktop/ORDESK-Vault';
const skills = 'C:/Users/John Joshua/.codex/skills';
const dest = path.join(vault, 'tools/codex/ponytail');
const names = ['ponytail', 'ponytail-review', 'ponytail-audit', 'ponytail-debt', 'ponytail-gain', 'ponytail-help'];
const marker = '<!-- CODEX-PONYTAIL-20261029 -->';
const files = [path.join(vault, '00_INDEX.md'), path.join(vault, 'NEXT.md'), 'C:/Users/John Joshua/.codex/AGENTS.md'];
const before = files.map(p => fs.readFileSync(p));
const lines = before.map(b => b.toString('utf8').replace(/\r\n/g, '\n'));
assert(lines.every(s => !s.includes(marker)), 'Ponytail pointers already recorded');
assert(!fs.existsSync(dest), 'Vault destination already exists');
for (const name of names) {
  const entry = fs.readFileSync(path.join(skills, name, 'SKILL.md'), 'utf8');
  assert(entry.startsWith('---'), 'Missing skill frontmatter: ' + name);
  assert(entry.includes('name: ' + name), 'Wrong skill name: ' + name);
}
const note = `# Ponytail - Codex only\n\nInstalled: 29 October 2026. Source: https://github.com/DietrichGebert/ponytail\nMethod: official Codex skill-installer helper, six skills only. This is a skills installation, not the native plugin/marketplace install. No lifecycle hooks, Claude settings, mode flag or band installed.\n\n## Paths\n- Active Codex skills: C:/Users/John Joshua/.codex/skills/ponytail*\n- Vault reference copies: tools/codex/ponytail/skills/\n- Skills: ${names.join(', ')}.\n\n## Use\nAvailable on the next Codex turn. Ask for Ponytail on a coding task or invoke the relevant skill. Review/audit/debt/gain are task-specific; do not automatically run six workflows. Read only the selected SKILL.md when needed. Vault copies alone do not activate skills. Native plugin hooks and persistent mode switching are not installed.\n\nProject AGENTS.md and security/check/delivery rules take priority. Do not overwrite project instructions with upstream AGENTS.md. Claude uses its own configuration; this installation is Codex only.\n\n## Verification\nSix local SKILL.md names/frontmatter checked, all copied files hash-compared; paths/hashes in manifest.json. No browser/runtime tests needed for documentation-only installation. Runtime discovery and actual usage savings remain unmeasured. Upstream benchmark percentages are not measurements for John's setup.\n`;
assert(lines[0].includes('## Changelog ng INDEX\n'));
lines[0] = lines[0].replace('## Changelog ng INDEX\n', `## Changelog ng INDEX\n- 2026-10-29: ${marker} Ponytail six Codex skills installed; vault copies and setup: [[tools/codex/ponytail/README]]. Skills only, no Claude hooks/settings, savings unmeasured.\n`);
const checkpoint = '## Current workflow checkpoint - 29 October 2026\n';
assert(lines[1].includes(checkpoint));
lines[1] = lines[1].replace(checkpoint, checkpoint + `- ${marker} Codex-only Ponytail skills installed and mirrored in [[tools/codex/ponytail/README]]; use relevant skill only. Native plugin/hooks not installed; next-turn discovery and usage impact unverified.\n`);
lines[2] += `\n${marker}\n## Ponytail - Codex only\nInstalled skills: ponytail, ponytail-review, ponytail-audit, ponytail-debt, ponytail-gain, ponytail-help. Use only the relevant skill when needed; no automatic six-skill pipeline. Follow project/security/check rules. ORDESK setup note: tools/codex/ponytail/README.md in the vault. No Claude hooks or settings.\n`;
const backup = 'C:/xampp/htdocs/monitoring_system/_codex_backups/ponytail_codex_20261029';
assert(!fs.existsSync(backup), 'Backup already exists');
fs.mkdirSync(backup, {recursive:true});
before.forEach((b, i) => fs.writeFileSync(path.join(backup, i + '-' + path.basename(files[i])), b));
fs.mkdirSync(dest, {recursive:true});
const manifest = [];
function copyTree(src, target) {
  fs.mkdirSync(target, {recursive:true});
  for (const e of fs.readdirSync(src, {withFileTypes:true})) {
    const from = path.join(src, e.name), to = path.join(target, e.name);
    assert(!e.isSymbolicLink(), 'Unexpected symlink');
    if (e.isDirectory()) copyTree(from, to);
    else {
      const b = fs.readFileSync(from);
      fs.writeFileSync(to, b);
      assert(fs.readFileSync(to).equals(b));
      manifest.push({file:path.relative(dest, to).replace(/\\/g, '/'), sha256:crypto.createHash('sha256').update(b).digest('hex')});
    }
  }
}
for (const name of names) copyTree(path.join(skills, name), path.join(dest, 'skills', name));
fs.writeFileSync(path.join(dest, 'README.md'), note);
fs.writeFileSync(path.join(dest, 'manifest.json'), JSON.stringify({source:'https://github.com/DietrichGebert/ponytail', installed:'2026-10-29', method:'Codex skills only; no hooks', files:manifest}, null, 2));
files.forEach((p, i) => {
  const out = Buffer.from(lines[i].replace(/\n/g, before[i].includes(Buffer.from('\r\n')) ? '\r\n' : '\n'));
  fs.writeFileSync(p, out);
  assert(fs.readFileSync(p).equals(out));
});
console.log(`PASS: ${names.length} Codex skills validated, ${manifest.length} vault files hash-verified; setup note, INDEX, NEXT and Codex-only pointer recorded. No Claude files changed by this installation.`);
