from edit import *
replace('tasks/support-calendar/check.php', "if($group===1){", "if($group===1){\n    check(function_exists('ss_calendar_context'),'selected-day return context has strict shared contract');")
replace('tasks/support-calendar/check.php', "check($dom->query('//details[@open]')->length===1,'calendar-selected preference controls are open');", "check($dom->query('//details[@open]')->length===1,'calendar-selected preference controls are open');\n    check($dom->evaluate('string(//input[@name=\"preferred_end_date\"]/@value)')==='2035-02-03','selected day prefills both start and end');")
replace('tasks/support-calendar/check.php', '}else{\n', "}else{\n    check(function_exists('sc_gantt_page'),'bounded public Gantt projection exists');\n")
