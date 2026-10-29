const fs = require('fs');
const path = require('path');
const crypto = require('crypto');
const root = 'C:/xampp/htdocs/monitoring_system';
const vault = 'C:/Users/John Joshua/Desktop/ORDESK-Vault';
const work = path.join(root, '.work/assistant_separation_20261029');
const marker = '<!-- ASSISTANT-SEPARATION-20261029 -->';
const shared = `${marker}\n## Separate assistants - John, 29 October 2026\n- Codex and Claude are independent assistants. Codex uses global/project AGENTS.md and its own memory, agents and skills; Claude uses global/project CLAUDE.md and its own memory, agents and skills. Neither loads the other's private configuration or memory by default.\n- Share only relevant project facts, approved requirements and patch/live status through the vault. Older same-brain, cross-memory, mandatory support/reviewer and automatic cross-assistant fallback instructions are superseded. Cross-assistant handoff only when John explicitly requests it.\n- Each assistant handles its own session. For ORDESK, small tasks stay with the main assistant under rules/agent-context-budget.md. Security, source inspection, planning, checks and delivery requirements remain in force.\n\n`;
function replaceOnce(s, old, next) {
  if (!s.includes(old)) throw new Error('Missing expected text: ' + old.slice(0, 90));
  return s.replace(old, next);
}
const changes = [];
function change(file, transform) {
  const before = fs.readFileSync(file);
  let text = before.toString('utf8').replace(/\r\n/g, '\n');
  if (text.includes(marker)) throw new Error('Already separated: ' + file);
  text = transform(text);
  const after = Buffer.from(text.replace(/\n/g, before.includes(Buffer.from('\r\n')) ? '\r\n' : '\n'));
  changes.push({file, before, after});
}
change('C:/Users/John Joshua/.codex/AGENTS.md', s => {
  s = replaceOnce(s, 'Ang AGENTS.md/CLAUDE.md ng project ang nananaig.', 'Ang AGENTS.md ng project ang nananaig.');
  s = replaceOnce(s, 'Wika: Taglish, maikli. IKAW ang pangunahing gumagawa. Si Claude Code ay alalay lang (tipid sa usage niya). Iisang utak kayo: mag-isip ka nang eksaktong tulad ni Claude Code.', 'Wika: Taglish, maikli. Codex ang gumagawa sa sariling session.');
  s = s.replace(/## Iisang utak: gamitin ang parehong kaalaman\n[\s\S]*?(?=## Paano mag-isip)/, '## Codex context\n- Basahin ang project AGENTS.md at relevant vault note; sariling memory, agents at skills lang. Partial read at rg; huwag basahin ang buong repo, backups, vendor, uploads, storage o .git.\n- Pagkatapos ng patch o desisyon, i-update ang project vault/checkpoint.\n\n');
  s = replaceOnce(s, '## Paano mag-isip (parang Claude Code)', '## Plano, edit at review');
  s = s.replace(/^3\. Roles:.*$/m, '3. Codex ang magplano, gumawa at magsuri ng diff. Maliit na task: main agent lang. Gumamit lang ng sariling agents kapag kailangan at pinapayagan ng current project/platform rules; walang mandatory role relay.');
  s = s.replace(/## Codex muna sa LAHAT \(John, 2026-10-27\)\n[\s\S]*?(?=## Dashboard period picker)/, shared + '- ALWAYS UPDATE: bagong project rule/desisyon -> project vault rules note + INDEX changelog, at sariling global AGENTS.md kung applicable.\n\n');
  return s;
});
change(path.join(root, 'AGENTS.md'), s => replaceOnce(s, '## Paraan ng pag-edit (Codex ang gumagawa; kapareho ng pag-iisip ni Claude)', '## Paraan ng pag-edit (Codex)') .replace('\n\n', '\n\n' + shared));
change('C:/Users/John Joshua/.claude/CLAUDE.md', s => {
  s = s.replace(/^## Claude ang pangunahing gumagawa.*\n/, '## Claude ang gumagawa sa sariling session\n');
  s = s.replace(/^- Usage fallback .*\n/m, '');
  s = s.replace(/^- Si Claude Code ang direktang.*\n/m, '- Si Claude Code ang direktang gumagawa sa sariling Claude session; independent ang Codex session.\n');
  s = s.replace(/^- ALWAYS UPDATE:.*\n/m, '- ALWAYS UPDATE: bagong project rule/desisyon -> project vault rules note + INDEX changelog, at sariling global CLAUDE.md kung applicable.\n');
  s = s.replace('Codex fork_turns="none" when supported. ', '');
  return s.replace('\n\n', '\n\n' + shared);
});
change(path.join(root, 'CLAUDE.md'), s => {
  s = s.replace('Codex: `fork_turns="none"` when supported; no full chat copying.', 'No full chat copying.');
  const start = s.indexOf('## Agent pipeline (automatic, mandatory)');
  const end = s.indexOf('## Dashboard period picker', start);
  if (start < 0 || end < 0) throw new Error('Missing Claude pipeline boundaries');
  s = s.slice(0, start) + '## Claude workflow\nPlan -> implement -> verify. Small tasks stay with Claude main; useful bounded delegation uses Claude agents only under rules/agent-context-budget.md. No mandatory agent relay or automatic Codex handoff. Preserve fix sweep, security, checks, delivery and vault updates.\n\n' + s.slice(end);
  return s.replace('\n\n', '\n\n' + shared);
});
change(path.join(vault, 'rules/agent-context-budget.md'), s => {
  s = replaceOnce(s, '- Codex ang pangunahing gumagawa sa current Codex session; Claude support/fallback ayon sa authorized handoff. Huwag mag-launch ng second orchestrator o nested codex exec.', '- Codex handles Codex sessions; Claude handles Claude sessions independently. No automatic support/reviewer or cross-assistant fallback; handoff only on John\'s explicit request. Huwag mag-launch ng second orchestrator o nested codex exec.');
  return s.replace('## Main session', shared + '## Main session');
});
change(path.join(vault, '00_INDEX.md'), s => {
  s = s.replace('Current agent/skill routing (29 October 2026):', shared + 'Current agent/skill routing (29 October 2026):');
  s = s.replace('| Pangunahing gumagawa: Claude + subagents + advisor (binawi ang Codex-first) | [[rules/agents-team]] |', '| Independent Codex / Claude sessions; shared project facts only | [[rules/agent-context-budget]] |');
  return replaceOnce(s, '## Changelog ng INDEX\n', '## Changelog ng INDEX\n- 2026-10-29: John separated Codex and Claude instructions, memory, agents and skills. Shared vault facts only; no automatic assistant relay/fallback. Global/project pointers updated; configuration only, usage reduction unmeasured.\n');
});
change(path.join(vault, 'NEXT.md'), s => replaceOnce(s, '<!-- ORDESK-CONTEXT-20261029 -->', shared + '<!-- ORDESK-CONTEXT-20261029 -->').replace('- Decisions: main-agent default', '- Decisions: independent Codex/Claude sessions; each uses its own instructions/memory/agents/skills, shared vault facts only; no automatic cross-assistant handoff. Main-agent default'));
fs.mkdirSync(work, {recursive:true});
const backup = path.join(root, '_codex_backups/assistant_separation_20261029');
if (process.argv.includes('--apply')) {
  const plan = JSON.parse(fs.readFileSync(path.join(work, 'review.json'), 'utf8'));
  for (const c of changes) {
    const saved = plan.find(p => p.file === c.file);
    if (!saved || saved.beforeHash !== crypto.createHash('sha256').update(c.before).digest('hex')) throw new Error('Source changed: ' + c.file);
  }
  fs.mkdirSync(backup, {recursive:true});
  changes.forEach((c, i) => {
    const dest = path.join(backup, String(i) + '-' + path.basename(c.file));
    if (fs.existsSync(dest)) throw new Error('Backup exists: ' + dest);
    fs.writeFileSync(dest, c.before);
  });
  changes.forEach(c => fs.writeFileSync(c.file, c.after));
  changes.forEach(c => { if (!fs.readFileSync(c.file).equals(c.after)) throw new Error('Write verification failed'); });
  console.log('PASS: 7 configuration/vault files updated and byte-verified; originals backed up. No runtime files changed.');
} else {
  const review = changes.map((c, i) => {
    const target = path.join(work, String(i) + '-' + path.basename(c.file));
    fs.writeFileSync(target, c.after);
    return {file:c.file, beforeHash:crypto.createHash('sha256').update(c.before).digest('hex'), proposed:target, beforeLines:c.before.toString().split('\n').length, afterLines:c.after.toString().split('\n').length};
  });
  fs.writeFileSync(path.join(work, 'review.json'), JSON.stringify(review, null, 2));
  console.log(JSON.stringify(review, null, 2));
}
