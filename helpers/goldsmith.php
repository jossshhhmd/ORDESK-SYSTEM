<?php
/* PATCH 204: OGAL Branch is view-only; OFJI processing belongs to Stock Control */
/* PATCH 200: OGAL routes through OFJI / Stock Control; central Goldsmith matrix */

if (!function_exists('ordesk_goldsmith_workspaces')) {
    function ordesk_goldsmith_workspaces() {
        return ['OFAR', 'OMOA', 'OBIC', 'OFJI', 'SWASIA'];
    }
}

if (!function_exists('ordesk_goldsmith_normalize_workspace')) {
    function ordesk_goldsmith_normalize_workspace($value) {
        $value = strtoupper(trim((string)$value));
        $map = [
            'OGAL' => 'OFJI',
            'STOCK CONTROL' => 'OFJI',
            'STOCK_CONTROL' => 'OFJI',
            'STOCK MANAGEMENT' => 'OFJI',
            'STOCK MANAGEMENT / STOCK CONTROL' => 'OFJI',
            'SW PROD' => 'OFJI',
            'SW' => 'OFJI',
            'SW ASIA' => 'SWASIA',
            'SW-ASIA' => 'SWASIA',
            'SW ASIAN' => 'SWASIA',
            'SWASIA' => 'SWASIA',
            'OUTSOURCE' => 'OBIC',
            'OUTSOURCE OBIC' => 'OBIC',
            'OUTSOURCE SUPPLIER' => 'OBIC',
        ];
        $value = $map[$value] ?? $value;
        return in_array($value, ordesk_goldsmith_workspaces(), true) ? $value : '';
    }
}

if (!function_exists('ordesk_goldsmith_workspace_label')) {
    function ordesk_goldsmith_workspace_label($value) {
        $value = ordesk_goldsmith_normalize_workspace($value);
        if ($value === 'OBIC') return 'OBIC — Outsource';
        if ($value === 'OFJI') return 'OFJI — Stock Control';
        if ($value === 'SWASIA') return 'SW Asia';
        return $value;
    }
}

if (!function_exists('ordesk_goldsmith_actual_name_matrix')) {
    function ordesk_goldsmith_actual_name_matrix() {
        return [
            'OFAR' => ['Edgar'],
            'OMOA' => ['Sandy'],
            'OBIC' => ['Kuya Rod'],
            'OFJI' => ['Edgar', 'Out Source', 'SW PRODUCTION'],
            'SWASIA' => ['SW Asia'],
        ];
    }
}

if (!function_exists('ordesk_goldsmith_actual_names')) {
    function ordesk_goldsmith_actual_names($workspace) {
        $workspace = ordesk_goldsmith_normalize_workspace($workspace);
        $matrix = ordesk_goldsmith_actual_name_matrix();
        return $matrix[$workspace] ?? [];
    }
}

if (!function_exists('ordesk_goldsmith_actual_name_valid')) {
    function ordesk_goldsmith_actual_name_valid($workspace, $name) {
        $name = trim((string)$name);
        if ($name === '') return false;
        foreach (ordesk_goldsmith_actual_names($workspace) as $allowed) {
            if (strcasecmp($allowed, $name) === 0) return true;
        }
        return false;
    }
}

if (!function_exists('ordesk_goldsmith_remarks_label')) {
    function ordesk_goldsmith_remarks_label($workspace) {
        $workspace = ordesk_goldsmith_normalize_workspace($workspace);
        return ($workspace !== '' ? $workspace : 'Goldsmith') . ' Remarks';
    }
}

if (!function_exists('ordesk_goldsmith_can_process')) {
    function ordesk_goldsmith_can_process($workspace, $isAdmin, $isStockTeam, $isBranchUser, $branch) {
        if ($isAdmin) return true;
        $workspace = ordesk_goldsmith_normalize_workspace($workspace);
        $branch = function_exists('ordesk_normalize_branch_code')
            ? ordesk_normalize_branch_code($branch)
            : strtoupper(trim((string)$branch));
        if ($isStockTeam) return $workspace === 'OFJI';
        if (!$isBranchUser) return false;
        // OGAL is the originating Branch only. Its Goldsmith record is view-only;
        // OFJI processing actions belong exclusively to Stock Control.
        if ($branch === 'OGAL') return false;
        return in_array($branch, ['OFAR', 'OMOA', 'OBIC', 'SWASIA'], true)
            && $branch === $workspace;
    }
}

if (!function_exists('ordesk_goldsmith_status_options')) {
    function ordesk_goldsmith_status_options() {
        return [
            'PENDING' => 'Pending',
            'IN_PROGRESS' => 'In Progress',
            'COMPLETED' => 'Completed',
            'UNABLE_TO_COMPLETE' => 'Unable to Complete',
            'CANCELLED' => 'Cancelled',
        ];
    }
}
