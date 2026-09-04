ORDESK FAVICON INSTALLATION

1. Copy the entire "favicon" folder into:
   C:\xampp\htdocs\monitoring-system\assets\favicon\

2. Paste the contents of favicon_head_snippet.txt inside the <head> section
   of the shared layout/header file used by ORDESK.

3. Remove any old favicon line pointing to XAMPP, such as:
   <link rel="icon" href="/dashboard/images/favicon.png">

4. Restart Apache, then press Ctrl + F5.
   If the old icon remains, clear the browser cache or change ?v=1 to ?v=2.

Included files:
- favicon.ico
- favicon-16x16.png
- favicon-32x32.png
- favicon-48x48.png
- apple-touch-icon.png
- android-chrome-192x192.png
- android-chrome-512x512.png
- site.webmanifest
- favicon_head_snippet.txt
