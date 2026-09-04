<?php
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$role = $_SESSION["role"] ?? "";
$user_branch = $_SESSION["branch"] ?? "";

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function getPouch($conn, $pouch_id) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM pouches WHERE id = ? LIMIT 1");
    if (!$stmt) return null;

    mysqli_stmt_bind_param($stmt, "i", $pouch_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    return $result ? mysqli_fetch_assoc($result) : null;
}

function getReceiptByPouch($conn, $pouch_id) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM pouch_receipts WHERE pouch_id = ? ORDER BY id DESC LIMIT 1");
    if (!$stmt) return null;

    mysqli_stmt_bind_param($stmt, "i", $pouch_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    return $result ? mysqli_fetch_assoc($result) : null;
}

function getReceiptByNo($conn, $receipt_no) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM pouch_receipts WHERE receipt_no = ? ORDER BY id DESC LIMIT 1");
    if (!$stmt) return null;

    mysqli_stmt_bind_param($stmt, "s", $receipt_no);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    return $result ? mysqli_fetch_assoc($result) : null;
}

function getPouchItems($conn, $pouch_id) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM pouch_items WHERE pouch_id = ? ORDER BY created_at ASC");
    if (!$stmt) return false;

    mysqli_stmt_bind_param($stmt, "i", $pouch_id);
    mysqli_stmt_execute($stmt);

    return mysqli_stmt_get_result($stmt);
}

function canViewPouch($pouch, $role, $user_branch) {
    if (!$pouch) return false;

    if ($role === "ADMIN" || $role === "STOCK_CONTROL") {
        return true;
    }

    if ($role === "RETAIL") {
        return (
            $pouch["source_branch"] === $user_branch ||
            $pouch["current_branch"] === $user_branch ||
            $pouch["target_branch"] === $user_branch
        );
    }

    return false;
}

function formatDateTimeNice($date, $time) {
    $raw = trim((string)$date . " " . (string)$time);
    $timestamp = strtotime($raw);

    if (!$timestamp) {
        return trim((string)$date . ", " . (string)$time);
    }

    return date("F j, Y, g:i A", $timestamp);
}

function formatDateNice($datetime) {
    $timestamp = strtotime((string)$datetime);

    if (!$timestamp) {
        return (string)$datetime;
    }

    return date("F j, Y, g:i A", $timestamp);
}

$pouch_id = intval($_GET["pouch_id"] ?? 0);
$receipt_no = trim($_GET["receipt_no"] ?? "");

$receipt = null;
$pouch = null;
$error = "";

if ($pouch_id > 0) {
    $pouch = getPouch($conn, $pouch_id);
    $receipt = getReceiptByPouch($conn, $pouch_id);
} elseif ($receipt_no !== "") {
    $receipt = getReceiptByNo($conn, $receipt_no);

    if ($receipt) {
        $pouch = getPouch($conn, intval($receipt["pouch_id"]));
    }
} else {
    $error = "Missing receipt reference.";
}

if (!$error && (!$pouch || !$receipt)) {
    $error = "Receipt not found.";
}

if (!$error && !canViewPouch($pouch, $role, $user_branch)) {
    $error = "Access denied.";
}

$itemRows = [];
$totalQty = 0;

if (!$error) {
    $items = getPouchItems($conn, intval($pouch["id"]));

    if ($items) {
        while ($item = mysqli_fetch_assoc($items)) {
            $itemRows[] = $item;
            $totalQty += intval($item["quantity"]);
        }
    }
}

$backUrl = $_SERVER["HTTP_REFERER"] ?? "reports.php";
$preparedBy = $_SESSION["full_name"] ?? ($_SESSION["email"] ?? "System User");
$printedAt = date("F j, Y, g:i A");
$receivedNice = !$error ? formatDateTimeNice($receipt["received_date"] ?? "", $receipt["received_time"] ?? "") : "";
$createdNice = !$error ? formatDateNice($pouch["created_at"] ?? "") : "";
$updatedNice = !$error ? formatDateNice($pouch["updated_at"] ?? "") : "";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <!-- ORDESK favicon and browser branding -->
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <link rel="icon" type="image/png" sizes="48x48" href="assets/favicon-48x48.png?v=20260608">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png?v=20260608">
    <link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16x16.png?v=20260608">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=20260608">
    <link rel="manifest" href="assets/site.webmanifest?v=20260608">
    <meta name="theme-color" content="#075BCF">

    <meta charset="UTF-8">
    <title>Pouch Receipt | Monitoring System</title>
    <!-- PATCH 31: Signature Only Receipt -->
    <style>
        * {
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        :root {
            --blue: #244a95;
            --blue2: #2e5dbd;
            --ink: #0b2453;
            --muted: #64748b;
            --line: #dbe7fb;
            --soft: #f5f8fe;
        }

        body {
            margin: 0;
            background: #eef3fa;
            color: var(--ink);
        }

        .page {
            max-width: 980px;
            margin: 28px auto;
            padding: 0 18px;
        }

        .toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }

        .toolbar h1 {
            margin: 0;
            color: var(--blue);
            font-size: 30px;
        }

        .toolbar-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn {
            border: none;
            padding: 11px 16px;
            border-radius: 10px;
            cursor: pointer;
            font-weight: bold;
            text-decoration: none;
            display: inline-block;
            font-size: 13px;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--blue2), var(--blue));
            color: white;
        }

        .btn-light {
            background: #ffffff;
            color: var(--blue);
            border: 1px solid var(--line);
        }

        .print-tip {
            color: var(--muted);
            font-size: 12px;
            margin-top: 8px;
            font-weight: 600;
        }

        .receipt-paper {
            background: white;
            border-radius: 22px;
            box-shadow: 0 15px 45px rgba(0,0,0,0.10);
            border: 1px solid var(--line);
            overflow: hidden;
        }

        .receipt-top {
            padding: 28px 32px;
            background:
                linear-gradient(135deg, rgba(46,93,189,.98), rgba(36,74,149,.98)),
                radial-gradient(circle at top right, rgba(255,255,255,.2), transparent 35%);
            color: white;
        }

        .brand-line {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 18px;
            flex-wrap: wrap;
        }

        .brand-title {
            margin: 0;
            font-size: 28px;
            letter-spacing: .02em;
            line-height: 1.15;
        }

        .brand-subtitle {
            margin: 8px 0 0;
            font-size: 13px;
            color: rgba(255,255,255,.86);
            font-weight: 700;
            line-height: 1.45;
        }

        .receipt-number-box {
            background: rgba(255,255,255,.16);
            border: 1px solid rgba(255,255,255,.28);
            padding: 14px 16px;
            border-radius: 16px;
            text-align: right;
            min-width: 230px;
        }

        .receipt-number-box small {
            display: block;
            color: rgba(255,255,255,.78);
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .08em;
            margin-bottom: 5px;
        }

        .receipt-number-box strong {
            font-size: 18px;
            overflow-wrap: anywhere;
        }

        .receipt-body {
            padding: 30px 32px 34px;
        }

        .status-strip {
            display: grid;
            grid-template-columns: 1.4fr 1fr 1fr;
            gap: 14px;
            margin-bottom: 22px;
        }

        .status-card {
            background: var(--soft);
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: 16px;
        }

        .label {
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: .09em;
            color: var(--muted);
            font-weight: 900;
            margin-bottom: 7px;
        }

        .value {
            font-size: 16px;
            font-weight: 900;
            color: var(--ink);
            overflow-wrap: anywhere;
        }

        .pill {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 999px;
            background: #e8fbff;
            color: #087b8f;
            border: 1px solid #c7f3fb;
            font-size: 12px;
            font-weight: 900;
        }

        .section {
            margin-top: 24px;
        }

        .section-title {
            margin: 0 0 12px;
            color: var(--blue);
            font-size: 18px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section-title::before {
            content: "";
            width: 5px;
            height: 20px;
            border-radius: 999px;
            background: linear-gradient(180deg, var(--blue2), var(--blue));
            display: inline-block;
        }

        .details-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 14px;
        }

        .detail-box {
            background: #fbfdff;
            border: 1px solid var(--line);
            border-radius: 14px;
            padding: 14px;
            min-height: 74px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid var(--line);
            border-radius: 14px;
            overflow: hidden;
        }

        th {
            background: #edf3ff;
            color: var(--blue);
            text-align: left;
            padding: 13px;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: .02em;
        }

        td {
            padding: 13px;
            border-bottom: 1px solid #edf2ff;
            color: #334155;
            font-size: 14px;
            vertical-align: top;
        }

        tbody tr:last-child td {
            border-bottom: none;
        }

        .total-row td {
            background: #f8fbff;
            color: var(--ink);
            font-weight: 900;
        }

        .signature-area {
            display: grid;
            grid-template-columns: 1.2fr .8fr;
            gap: 18px;
            align-items: stretch;
        }

        .signature-box {
            background: #fbfdff;
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: 16px;
            min-height: 210px;
        }

        .signature-frame {
            background: white;
            border: 1px dashed #b8c9e8;
            border-radius: 14px;
            height: 170px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 10px;
            overflow: hidden;
        }

        .signature-frame img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .no-signature {
            color: var(--muted);
            font-size: 13px;
            font-weight: 700;
        }

        .receiver-box {
            background: var(--soft);
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: 16px;
        }

        .receiver-name {
            margin-top: 16px;
            padding-top: 14px;
            border-top: 1px solid var(--line);
            font-size: 18px;
            font-weight: 900;
            color: var(--ink);
        }

        .footer {
            margin-top: 26px;
            padding-top: 16px;
            border-top: 1px solid var(--line);
            display: flex;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            color: var(--muted);
            font-size: 12px;
            font-weight: 700;
            line-height: 1.45;
        }

        .error {
            background: #ffe5e5;
            color: #b00020;
            padding: 16px;
            border-radius: 14px;
            margin-top: 16px;
            font-weight: bold;
            border: 1px solid #ffc9c9;
        }

        @media (max-width: 760px) {
            .status-strip,
            .details-grid,
            .signature-area {
                grid-template-columns: 1fr;
            }

            .receipt-number-box {
                text-align: left;
                width: 100%;
            }

            .receipt-body,
            .receipt-top {
                padding-left: 20px;
                padding-right: 20px;
            }
        }

        @media print {
            @page {
                size: A4;
                margin: 7mm;
            }

            * {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            body {
                background: white;
                font-size: 11px;
            }

            .toolbar {
                display: none !important;
            }

            .page {
                max-width: none;
                margin: 0;
                padding: 0;
            }

            .receipt-paper {
                box-shadow: none;
                border-radius: 0;
                border: none;
            }

            .receipt-top {
                padding: 12px 16px;
            }

            .brand-title {
                font-size: 22px;
            }

            .brand-subtitle {
                font-size: 10px;
                margin-top: 4px;
                line-height: 1.25;
            }

            .receipt-number-box {
                padding: 8px 10px;
                border-radius: 10px;
                min-width: 190px;
            }

            .receipt-number-box strong {
                font-size: 13px;
            }

            .receipt-body {
                padding: 12px 16px 14px;
            }

            .status-strip {
                grid-template-columns: 1.2fr .8fr 1fr;
                gap: 8px;
                margin-bottom: 10px;
            }

            .status-card,
            .detail-box,
            .signature-box,
            .receiver-box {
                padding: 8px;
                border-radius: 10px;
                min-height: auto;
            }

            .label {
                font-size: 8px;
                margin-bottom: 4px;
                letter-spacing: .06em;
            }

            .value {
                font-size: 11px;
            }

            .pill {
                padding: 3px 7px;
                font-size: 9px;
            }

            .section {
                margin-top: 10px;
                break-inside: auto;
            }

            .section-title {
                font-size: 13px;
                margin-bottom: 7px;
            }

            .section-title::before {
                height: 14px;
                width: 4px;
            }

            .details-grid {
                grid-template-columns: repeat(3, 1fr);
                gap: 8px;
            }

            table {
                font-size: 10px;
                border-radius: 8px;
            }

            th {
                padding: 7px;
                font-size: 9px;
            }

            td {
                padding: 6px 7px;
                font-size: 10px;
            }

            .signature-area {
                grid-template-columns: 1fr .85fr;
                gap: 10px;
                break-inside: avoid;
            }

            .signature-box {
                min-height: auto;
            }

            .signature-frame {
                height: 95px;
                padding: 5px;
                border-radius: 8px;
            }

            .receiver-name {
                margin-top: 8px;
                padding-top: 8px;
                font-size: 12px;
            }

            .receiver-box div[style] {
                margin-top: 8px !important;
            }

            .footer {
                margin-top: 10px;
                padding-top: 8px;
                font-size: 9px;
            }
        }
    </style>
</head>
<body>

<div class="page">
    <div class="toolbar">
        <div>
            <h1>Pouch Receipt</h1>
            <div class="print-tip">Tip: Click Print Receipt, then choose “Save as PDF” if you need a PDF copy.</div>
        </div>

        <div class="toolbar-actions">
            <a href="<?php echo h($backUrl); ?>" class="btn btn-light">Back</a>
            <?php if (!$error): ?>
                <button type="button" onclick="window.print()" class="btn btn-primary">Print Receipt</button>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($error): ?>
        <div class="error"><?php echo h($error); ?></div>
    <?php else: ?>
        <div class="receipt-paper">
            <div class="receipt-top">
                <div class="brand-line">
                    <div>
                        <h2 class="brand-title">Pouch Delivery Receipt</h2>
                        <p class="brand-subtitle">
                            Ocampo's Fine Jewellery<br>
                            Official receiving proof with item summary and signature record.
                        </p>
                    </div>

                    <div class="receipt-number-box">
                        <small>Receipt No.</small>
                        <strong><?php echo h($receipt["receipt_no"]); ?></strong>
                    </div>
                </div>
            </div>

            <div class="receipt-body">
                <div class="status-strip">
                    <div class="status-card">
                        <div class="label">Pouch Code</div>
                        <div class="value"><?php echo h($pouch["pouch_code"]); ?></div>
                    </div>

                    <div class="status-card">
                        <div class="label">Current Status</div>
                        <div class="value"><span class="pill"><?php echo h($pouch["status"]); ?></span></div>
                    </div>

                    <div class="status-card">
                        <div class="label">Date / Time Received</div>
                        <div class="value"><?php echo h($receivedNice); ?></div>
                    </div>
                </div>

                <div class="section">
                    <h3 class="section-title">Pouch Movement Details</h3>

                    <div class="details-grid">
                        <div class="detail-box">
                            <div class="label">Source Branch</div>
                            <div class="value"><?php echo h($pouch["source_branch"] ?: "-"); ?></div>
                        </div>

                        <div class="detail-box">
                            <div class="label">Current Branch</div>
                            <div class="value"><?php echo h($pouch["current_branch"] ?: "-"); ?></div>
                        </div>

                        <div class="detail-box">
                            <div class="label">Target Branch</div>
                            <div class="value"><?php echo h($pouch["target_branch"] ?: "-"); ?></div>
                        </div>

                        <div class="detail-box">
                            <div class="label">Receive Mode</div>
                            <div class="value"><?php echo h($receipt["receive_mode"] ?: "-"); ?></div>
                        </div>

                        <div class="detail-box">
                            <div class="label">Created At</div>
                            <div class="value"><?php echo h($createdNice); ?></div>
                        </div>

                        <div class="detail-box">
                            <div class="label">Last Updated</div>
                            <div class="value"><?php echo h($updatedNice); ?></div>
                        </div>
                    </div>
                </div>

                <div class="section">
                    <h3 class="section-title">Pouch Items</h3>

                    <table>
                        <thead>
                            <tr>
                                <th style="width: 44%;">Item Code</th>
                                <th style="width: 34%;">Category</th>
                                <th style="width: 12%;">Quantity</th>
                                <th style="width: 10%;">No.</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (count($itemRows) > 0): ?>
                                <?php foreach ($itemRows as $index => $item): ?>
                                    <tr>
                                        <td><b><?php echo h($item["item_code"]); ?></b></td>
                                        <td><?php echo h($item["category"] ?: "-"); ?></td>
                                        <td><?php echo intval($item["quantity"]); ?></td>
                                        <td><?php echo intval($index + 1); ?></td>
                                    </tr>
                                <?php endforeach; ?>

                                <tr class="total-row">
                                    <td colspan="2">Total Quantity</td>
                                    <td><?php echo intval($totalQty); ?></td>
                                    <td></td>
                                </tr>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4">No items found.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="section">
                    <h3 class="section-title">Receiving Confirmation</h3>

                    <div class="signature-area">
                        <div class="signature-box">
                            <div class="label">Signature Proof</div>

                            <div class="signature-frame">
                                <?php if (!empty($receipt["signature_data_url"])): ?>
                                    <img src="<?php echo h($receipt["signature_data_url"]); ?>" alt="Receiver Signature">
                                <?php else: ?>
                                    <span class="no-signature">No signature saved.</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="receiver-box">
                            <div class="label">Received By</div>
                            <div class="receiver-name"><?php echo h($receipt["receiver_name"]); ?></div>

                            <div style="margin-top:18px;">
                                <div class="label">Receiving Branch</div>
                                <div class="value"><?php echo h($receipt["receiver_branch"] ?: "-"); ?></div>
                            </div>

                            <div style="margin-top:18px;">
                                <div class="label">Receipt Date / Time</div>
                                <div class="value"><?php echo h($receivedNice); ?></div>
                            </div>

                        </div>
                    </div>
                </div>

                <div class="footer">
                    <div>
                        Generated by Monitoring System<br>
                        Printed by: <?php echo h($preparedBy); ?>
                    </div>

                    <div style="text-align:right;">
                        Printed at: <?php echo h($printedAt); ?><br>
                        This document is system-generated.
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
