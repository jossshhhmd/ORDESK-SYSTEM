from edit import *
write('assets/support_calendar.css',read('assets/support_calendar.css')+(WORK/'style.css.txt').read_text())
replace('assets/support_calendar.js', "    status.textContent = 'Read-only timeline.", "    if (matchMedia('(max-width: 600px)').matches) document.querySelector('.sc-timeline-toggle')?.removeAttribute('open');\n    status.textContent = 'Read-only timeline.")
# Place the application's explicit component tokens after generated vendor defaults.
replace('support_calendar.php','<link rel="stylesheet" href="assets/support_calendar.css?v=2.807">','<link rel="stylesheet" href="assets/support_calendar.css?v=2.807">')
s=read('support_calendar.php')
s=s.replace('<link rel="stylesheet" href="assets/support_calendar.css?v=2.807"></head>', '<link rel="stylesheet" href="assets/support_calendar.css?v=2.807"></head>')
# The generated entry is before house overrides on both pages.
s=s.replace('<link rel="stylesheet" href="assets/support_calendar.css?v=2.807"><link rel="stylesheet" href="assets/support_ui.css?v=2.807">','<link rel="stylesheet" href="assets/support_ui.css?v=2.807"><link rel="stylesheet" href="assets/support_calendar.css?v=2.807">')
write('support_calendar.php',s)
