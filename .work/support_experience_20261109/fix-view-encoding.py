from edit import *
name='support_calendar.php';s=read(name)
assert 'Showing <?php' in s
for bad, good in [('\u00e2\u20ac\u201c','\u2013'),('\u00e2\u20ac\u201d','\u2014'),('\u00c2\u00b7','\u00b7')]:
    s=s.replace(bad,good)
write(name,s)
print('Corrected UTF-8 punctuation in the new Gantt template; original line endings retained.')
