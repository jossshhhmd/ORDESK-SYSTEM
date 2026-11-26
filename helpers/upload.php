<?php
/*
Shared upload hardening helpers for ORDESK.
- Extension allowlist
- MIME validation
- Dangerous file blocking
- Upload directory protection
*/

if (!defined("ORDESK_UPLOAD_MAX_BYTES")) {
    define("ORDESK_UPLOAD_MAX_BYTES", 10 * 1024 * 1024);
}

if (!function_exists("ordesk_upload_mime_map")) {
    function ordesk_upload_mime_map() {
        return [
            "jpg" => ["image/jpeg", "image/pjpeg"],
            "jpeg" => ["image/jpeg", "image/pjpeg"],
            "png" => ["image/png", "image/x-png"],
            "webp" => ["image/webp"],
            "pdf" => ["application/pdf", "application/x-pdf"],
            "doc" => [
                "application/msword",
                "application/vnd.ms-office",
                "application/x-ole-storage",
                "application/octet-stream"
            ],
            "docx" => [
                "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
                "application/zip",
                "application/octet-stream"
            ],
            "xls" => [
                "application/vnd.ms-excel",
                "application/vnd.ms-office",
                "application/x-ole-storage",
                "application/octet-stream"
            ],
            "xlsx" => [
                "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
                "application/zip",
                "application/octet-stream"
            ],
            "pptx" => [
                "application/vnd.openxmlformats-officedocument.presentationml.presentation",
                "application/zip",
                "application/octet-stream"
            ]
        ];
    }
}

if (!function_exists("ordesk_dangerous_upload_extensions")) {
    function ordesk_dangerous_upload_extensions() {
        return [
            "php", "php3", "php4", "php5", "phtml", "phar",
            "asp", "aspx", "jsp", "cgi", "pl", "py", "rb",
            "js", "mjs", "html", "htm", "svg", "xml",
            "exe", "dll", "bat", "cmd", "sh", "ps1", "vbs",
            "jar", "com", "scr", "msi"
        ];
    }
}

if (!function_exists("ordesk_dangerous_upload_mimes")) {
    function ordesk_dangerous_upload_mimes() {
        return [
            "application/x-php",
            "text/x-php",
            "text/html",
            "application/xhtml+xml",
            "image/svg+xml",
            "application/javascript",
            "text/javascript",
            "application/x-msdownload",
            "application/x-sh"
        ];
    }
}

if (!function_exists("ordesk_detect_upload_mime")) {
    function ordesk_detect_upload_mime($tmpName) {
        if (!is_string($tmpName) || $tmpName === "" || !is_file($tmpName)) {
            return "";
        }

        if (function_exists("finfo_open")) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = finfo_file($finfo, $tmpName);
                finfo_close($finfo);

                if (is_string($mime) && $mime !== "") {
                    return strtolower($mime);
                }
            }
        }

        if (function_exists("mime_content_type")) {
            $mime = mime_content_type($tmpName);
            if (is_string($mime) && $mime !== "") {
                return strtolower($mime);
            }
        }

        return "";
    }
}

if (!function_exists("ordesk_zip_contains_prefix")) {
    function ordesk_zip_contains_prefix($tmpName, $prefix) {
        if (!class_exists("ZipArchive")) {
            return true;
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpName) !== true) {
            return false;
        }

        $hasContentTypes = $zip->locateName("[Content_Types].xml") !== false;
        $hasExpectedFolder = false;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (is_string($name) && strpos($name, $prefix) === 0) {
                $hasExpectedFolder = true;
                break;
            }
        }

        $zip->close();
        return $hasContentTypes && $hasExpectedFolder;
    }
}

if (!function_exists("ordesk_validate_uploaded_file")) {
    function ordesk_validate_uploaded_file($tmpName, $originalName, $size, $error, $label = "Attachment", $maxBytes = ORDESK_UPLOAD_MAX_BYTES) {
        $error = intval($error);

        if ($error === UPLOAD_ERR_NO_FILE || trim((string)$originalName) === "") {
            return null;
        }

        if ($error !== UPLOAD_ERR_OK) {
            throw new Exception($label . " upload failed.");
        }

        $size = intval($size);
        if ($size <= 0) {
            throw new Exception($label . " is empty.");
        }

        if ($size > $maxBytes) {
            throw new Exception($label . " exceeds " . intval($maxBytes / 1024 / 1024) . "MB.");
        }

        $originalName = basename((string)$originalName);
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $mimeMap = ordesk_upload_mime_map();

        if ($extension === "" || !isset($mimeMap[$extension])) {
            throw new Exception($label . " file type is not allowed.");
        }

        if (in_array($extension, ordesk_dangerous_upload_extensions(), true)) {
            throw new Exception($label . " file type is blocked.");
        }

        if (!is_uploaded_file($tmpName)) {
            throw new Exception($label . " is not a valid uploaded file.");
        }

        $mime = ordesk_detect_upload_mime($tmpName);

        if ($mime !== "") {
            if (in_array($mime, ordesk_dangerous_upload_mimes(), true)) {
                throw new Exception($label . " content type is blocked.");
            }

            if (!in_array($mime, $mimeMap[$extension], true)) {
                throw new Exception($label . " content does not match the file extension.");
            }
        }

        if (in_array($extension, ["jpg", "jpeg", "png", "webp"], true) && function_exists("getimagesize")) {
            if (@getimagesize($tmpName) === false) {
                throw new Exception($label . " is not a valid image.");
            }
        }

        if ($extension === "pdf") {
            $handle = @fopen($tmpName, "rb");
            $header = $handle ? fread($handle, 5) : "";
            if ($handle) {
                fclose($handle);
            }

            if ($header !== "%PDF-") {
                throw new Exception($label . " is not a valid PDF.");
            }
        }

        if ($extension === "docx" && !ordesk_zip_contains_prefix($tmpName, "word/")) {
            throw new Exception($label . " is not a valid Word document.");
        }

        if ($extension === "xlsx" && !ordesk_zip_contains_prefix($tmpName, "xl/")) {
            throw new Exception($label . " is not a valid Excel workbook.");
        }

        if ($extension === "pptx" && !ordesk_zip_contains_prefix($tmpName, "ppt/")) {
            throw new Exception($label . " is not a valid PowerPoint file.");
        }

        return [
            "original_name" => $originalName,
            "extension" => $extension,
            "mime" => $mime,
            "size" => $size
        ];
    }
}

if (!function_exists("ordesk_upload_htaccess_content")) {
    function ordesk_upload_htaccess_content() {
        return "Options -Indexes\n"
            . "RemoveHandler .php .php3 .php4 .php5 .phtml .phar\n"
            . "RemoveType .php .php3 .php4 .php5 .phtml .phar\n"
            . "<FilesMatch \"\\.(php|php3|php4|php5|phtml|phar|asp|aspx|jsp|cgi|pl|py|rb|js|mjs|html?|svg|xml|exe|dll|bat|cmd|sh|ps1|vbs|jar|com|scr|msi)$\">\n"
            . "    Require all denied\n"
            . "</FilesMatch>\n"
            . "<IfModule mod_php.c>\n"
            . "    php_flag engine off\n"
            . "</IfModule>\n";
    }
}

if (!function_exists("ordesk_ensure_upload_dir")) {
    function ordesk_ensure_upload_dir($dir) {
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        if (!is_dir($dir) || !is_writable($dir)) {
            throw new Exception("Upload folder is not writable.");
        }

        $htaccess = rtrim($dir, "/\\") . DIRECTORY_SEPARATOR . ".htaccess";
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, ordesk_upload_htaccess_content(), LOCK_EX);
        }
    }
}
?>
