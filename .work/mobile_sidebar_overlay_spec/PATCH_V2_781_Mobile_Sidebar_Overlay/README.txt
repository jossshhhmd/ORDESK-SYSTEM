PATCH V2.781 - Mobile Sidebar Overlay

Kailangan muna: V2.780-compatible sidebar.php; ikumpara ang SHA-256 ng kasalukuyang hosting file sa Before SHA-256 sa MANIFEST.txt. Kung hindi tugma, huwag munang i-upload: maaaring mabura ang ibang pagbabago.

1. Gumawa at i-verify muna ang backup ng kasalukuyang sidebar.php sa hosting.
2. Ilagay ang sidebar.php sa application root, kapalit ng existing file.
3. Walang SQL. Walang asset na binago; walang bagong ?v= asset bump.

Paano i-verify sa live: tingnan ang View Page Source para sa <!-- patch-v2.781 -->, i-check ang Last Modified ng sidebar.php, at mag hard refresh. Sa phone, buksan ang Menu at subukan ang links, scroll at Close; subukan ang labas ng menu at notification bell pagkatapos isara. Tingnan din ang desktop. Hindi ito na-device/browser/live test.
