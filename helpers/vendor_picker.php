<?php
/** Prints the vendor list and picker assets for inputs marked data-vendor. Call once, inside a logged-in form. */
function vendor_picker() {
    $names = is_file(__DIR__ . '/vendor_list.php') ? require __DIR__ . '/vendor_list.php' : []; // no list = the field stays a plain text box
    echo '<link rel="stylesheet" href="assets/vendor_picker.css?v=2.1090c">',
        '<script type="application/json" id="vendorList">', json_encode($names, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), '</script>',
        '<script src="assets/vendor_picker.js?v=2.1090c" defer></script>';
}
