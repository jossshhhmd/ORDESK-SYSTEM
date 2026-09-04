<?php
/*
Shared password policy helpers for ORDESK.
*/

if (!function_exists("ordesk_compact_password_text")) {
    function ordesk_compact_password_text($value) {
        return preg_replace('/[^a-z0-9]/', '', strtolower((string)$value));
    }
}

if (!function_exists("ordesk_validate_password_policy")) {
    function ordesk_validate_password_policy($password, $email = "", $fullName = "") {
        $password = (string)$password;
        $compactPassword = ordesk_compact_password_text($password);
        $email = strtolower(trim((string)$email));
        $emailLocal = explode("@", $email)[0] ?? "";
        $compactEmail = ordesk_compact_password_text($email);
        $compactEmailLocal = ordesk_compact_password_text($emailLocal);
        $compactName = ordesk_compact_password_text($fullName);

        if (strlen($password) < 8) {
            return [false, "Password must be at least 8 characters."];
        }

        if (!preg_match('/[A-Z]/', $password)) {
            return [false, "Password must include at least one uppercase letter."];
        }

        if (!preg_match('/[a-z]/', $password)) {
            return [false, "Password must include at least one lowercase letter."];
        }

        if (!preg_match('/[0-9]/', $password)) {
            return [false, "Password must include at least one number."];
        }

        $blocked = [
            "12345678",
            "password",
            "password1",
            "password123",
            "admin",
            "admin123",
            "qwerty123",
            "welcome1",
            "monitoring123",
            "ordesk123",
            "ocampos123"
        ];

        if (in_array($compactPassword, $blocked, true)) {
            return [false, "Password is too common. Please choose a stronger password."];
        }

        if ($compactEmail !== "" && $compactPassword === $compactEmail) {
            return [false, "Password cannot be the same as the email address."];
        }

        if (strlen($compactEmailLocal) >= 4 && $compactPassword === $compactEmailLocal) {
            return [false, "Password cannot be the same as the email username."];
        }

        if (strlen($compactName) >= 4 && $compactPassword === $compactName) {
            return [false, "Password cannot be the same as the user's name."];
        }

        return [true, ""];
    }
}

if (!function_exists("ordesk_password_policy_text")) {
    function ordesk_password_policy_text() {
        return "Minimum 8 characters with uppercase, lowercase, and number.";
    }
}
?>
