const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const root = path.resolve(__dirname, '../..');
execFileSync(process.execPath, [path.join(__dirname, 'node_modules/@tailwindcss/cli/dist/index.mjs'), '-i', path.join(__dirname, 'input.css'), '-o', path.join(root, 'assets/audit_calendar_kpi_ui.css'), '--minify'], { stdio: 'inherit', cwd: __dirname });
const version = require('./node_modules/alpinejs/package.json').version;
if (version !== '3.17.5') throw new Error('Update the PHP asset version when upgrading Alpine.');
fs.writeFileSync(path.join(root, 'assets/calendar_kpi_alpine.min.js'), `/* Alpine.js ${version} | MIT | https://alpinejs.dev */\n` + fs.readFileSync(path.join(__dirname, 'node_modules/alpinejs/dist/cdn.min.js'), 'utf8'));
