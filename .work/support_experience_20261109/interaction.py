from edit import *
s=read('assets/support_calendar.js')
s=s.replace("document.querySelector('[data-sc-form]')", "document.querySelector('[data-sc-form], [data-support-request]')",1)
s=s.replace("document.querySelectorAll('a').forEach(link => link.addEventListener('click', event => {", "document.addEventListener('click', event => {\n    if (!event.target.closest('a')) return;",1)
s=s.replace("'Discard unsaved calendar changes?'", "'Discard unsaved changes?'",1)
s=s.replace("  }));\n  window.addEventListener", "  }, true);\n  window.addEventListener",1)
s=s.replace("  form.querySelector('select, input:not([type=\"hidden\"])')?.focus({ preventScroll: true });", "  if (form.matches('[data-sc-form]')) form.querySelector('select, input:not([type=\"hidden\"])')?.focus({ preventScroll: true });",1)
write('assets/support_calendar.js',s+(WORK/'interaction.js.txt').read_text())
replace('support_calendar.php','href="<?php echo ss_h($requestUrl); ?>"', 'data-sc-request href="<?php echo ss_h($requestUrl); ?>"') if read('support_calendar.php').count('href="<?php echo ss_h($requestUrl); ?>"')==1 else write('support_calendar.php',read('support_calendar.php').replace('href="<?php echo ss_h($requestUrl); ?>"','data-sc-request href="<?php echo ss_h($requestUrl); ?>"'))
