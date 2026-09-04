<?php
/* PATCH 226: ADL account linking for the dedicated @Adlocampos_bot. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/admin_supplies.php';
require_once __DIR__ . '/helpers/telegram_adl.php';

ordesk_require_login();
if (!supply_is_adl()) ordesk_forbidden('Only active ADL users can link a Telegram account.');
require_csrf_for_post();

function telegramAdlLinkH($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function telegramAdlLinkFlash($type,$message) { $_SESSION['telegram_adl_'.$type]=(string)$message; }
function telegramAdlLinkGetFlash($type) { $key='telegram_adl_'.$type; $value=(string)($_SESSION[$key]??''); unset($_SESSION[$key]); return $value; }

try { supply_ensure_schema($conn); telegramAdlEnsureTables($conn); } catch (Throwable $e) { http_response_code(500); exit('Unable to initialize ADL Telegram linking.'); }

$userId=intval($_SESSION['user_id']??0);
$config=telegramAdlConfig();
if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
    $action=(string)($_POST['action']??'');
    if ($action==='generate_code') {
        $result=telegramAdlGenerateLinkCode($conn,$userId,15);
        if (!empty($result['ok'])) {
            $_SESSION['telegram_adl_active_code']=(string)$result['code'];
            $_SESSION['telegram_adl_active_code_expires']=(string)$result['expires_at'];
            telegramAdlLinkFlash('success','A one-time ADL Telegram link code was created. It expires in 15 minutes.');
        } else telegramAdlLinkFlash('error',(string)($result['message']??'Unable to create Telegram link code.'));
        header('Location: telegram_adl_link.php'); exit;
    }
    if ($action==='unlink') {
        if (telegramAdlUnlinkUser($conn,$userId)) {
            unset($_SESSION['telegram_adl_active_code'],$_SESSION['telegram_adl_active_code_expires']);
            telegramAdlLinkFlash('success','Telegram was disconnected from this ADL account.');
        } else telegramAdlLinkFlash('error','Unable to disconnect Telegram.');
        header('Location: telegram_adl_link.php'); exit;
    }
    if ($action==='send_test') {
        $link=telegramAdlGetLinkByUserId($conn,$userId);
        if (!$link) telegramAdlLinkFlash('error','Link Telegram first before sending a test message.');
        else {
            $response=telegramAdlSendText((string)$link['chat_id'],"<b>ORDESK ADL Test</b>\n\nYour Telegram account is connected. New Branch supply requests will appear here with Approve and Decline actions.");
            telegramAdlLinkFlash(!empty($response['ok'])?'success':'error',!empty($response['ok'])?'Test message sent to Telegram.':'Telegram test failed: '.(string)($response['description']??'Unknown error'));
        }
        header('Location: telegram_adl_link.php'); exit;
    }
}

$link=telegramAdlGetLinkByUserId($conn,$userId);
$success=telegramAdlLinkGetFlash('success'); $error=telegramAdlLinkGetFlash('error');
$activeCode=trim((string)($_SESSION['telegram_adl_active_code']??''));
$activeCodeExpires=trim((string)($_SESSION['telegram_adl_active_code_expires']??''));
if ($activeCodeExpires!=='' && strtotime($activeCodeExpires)<time()) { $activeCode=''; unset($_SESSION['telegram_adl_active_code'],$_SESSION['telegram_adl_active_code_expires']); }
$botUsername=telegramAdlBotUsername();
$deepLink=($botUsername!==''&&$activeCode!=='')?'https://t.me/'.rawurlencode($botUsername).'?start='.rawurlencode($activeCode):'';
$configReady=trim((string)($config['bot_token']??''))!=='' && trim((string)($config['webhook_secret']??''))!=='' && trim((string)($config['action_secret']??''))!=='' && trim((string)($config['public_base_url']??''))!=='';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#075BCF">
<title>ADL Telegram Link | ORDESK</title><link rel="icon" href="assets/favicon.ico?v=20260608">
<style>
*{box-sizing:border-box;font-family:Arial,sans-serif!important}body{margin:0;color:#17233c;background:linear-gradient(135deg,#f8fbff,#eef4ff)}.main{margin-left:260px;padding:28px}.topbar,.card{background:#fff;border:1px solid #e1e8f7;border-radius:22px;box-shadow:0 10px 30px rgba(0,0,0,.06)}.topbar{padding:25px 28px;margin-bottom:18px}.topbar h1{margin:0;color:#244a95;font-size:30px}.topbar p,.card p{color:#667085;font-weight:600;line-height:1.5}.grid{display:grid;grid-template-columns:minmax(0,1fr) 360px;gap:18px}.card{padding:24px;margin-bottom:18px}.card h2{margin:0 0 8px;color:#244a95}.status,.message,.error{border-radius:16px;padding:14px 18px;margin-bottom:16px;font-weight:800}.good,.message{background:#e8f8ed;color:#147a32;border:1px solid #bfe8ca}.warn{background:#fff7df;color:#8a5a00;border:1px solid #f3d58b}.error{background:#ffe5e5;color:#b00020;border:1px solid #ffcaca}.code{display:block;padding:18px;margin:14px 0;text-align:center;border:2px dashed #8da9df;border-radius:16px;background:#f7faff;color:#173d86;font-size:28px;font-weight:900;letter-spacing:4px;user-select:all}.btn{border:0;border-radius:12px;padding:12px 16px;cursor:pointer;font-weight:800;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;margin:4px 6px 4px 0}.btn-primary{background:#245ac4;color:#fff}.btn-success{background:#16803b;color:#fff}.btn-danger{background:#c53535;color:#fff}.info{display:grid;gap:10px}.info-item{padding:12px;border:1px solid #e1e8f7;border-radius:13px;background:#f8fbff}.info-item span{display:block;color:#718096;font-size:11px;font-weight:800;text-transform:uppercase}.info-item b{display:block;margin-top:4px}.steps{padding-left:20px;color:#40506c;font-weight:700;line-height:1.6}.small{font-size:12px}@media(max-width:900px){.main{margin-left:0;padding:18px}.grid{grid-template-columns:1fr}}
</style>
</head>
<body>
<?php include __DIR__.'/sidebar.php'; ?>
<div class="main">
<div class="topbar"><h1>ADL Telegram Approval</h1><p>Receive Branch supply requests and decide through the dedicated ADL Telegram bot.</p></div>
<?php if($success!==''):?><div class="message"><?php echo telegramAdlLinkH($success);?></div><?php endif;?>
<?php if($error!==''):?><div class="error"><?php echo telegramAdlLinkH($error);?></div><?php endif;?>
<div class="grid"><div>
<div class="card"><h2>Connection Status</h2>
<?php if($link):?>
<div class="status good">Telegram is linked and active.</div>
<div class="info"><div class="info-item"><span>Telegram Name</span><b><?php echo telegramAdlLinkH($link['telegram_first_name']?:'-');?></b></div><div class="info-item"><span>Telegram Username</span><b><?php echo telegramAdlLinkH($link['telegram_username']!==''?'@'.$link['telegram_username']:'No username');?></b></div><div class="info-item"><span>Linked At</span><b><?php echo telegramAdlLinkH($link['linked_at']??'-');?></b></div></div>
<div style="margin-top:16px"><form method="POST"><?php echo csrf_field();?><input type="hidden" name="action" value="send_test"><button class="btn btn-success">Send Test Message</button></form><form method="POST" onsubmit="return confirm('Disconnect Telegram from this ADL account?');"><?php echo csrf_field();?><input type="hidden" name="action" value="unlink"><button class="btn btn-danger">Disconnect Telegram</button></form></div>
<?php else:?>
<div class="status warn">Telegram is not linked yet.</div>
<?php if(!$configReady):?><div class="error">Telegram server configuration is incomplete. Ask the System Admin to configure and register the dedicated ADL Telegram bot.</div><?php endif;?>
<?php if($activeCode!==''):?><p>Use this one-time code before it expires:</p><span class="code"><?php echo telegramAdlLinkH($activeCode);?></span><p class="small">Expires: <?php echo telegramAdlLinkH($activeCodeExpires);?></p><?php if($deepLink!==''):?><a class="btn btn-primary" href="<?php echo telegramAdlLinkH($deepLink);?>" target="_blank" rel="noopener">Open Telegram and Link</a><?php endif;?><p class="small">Manual option: send <b>/link <?php echo telegramAdlLinkH($activeCode);?></b> to the ADL bot.</p>
<?php else:?><form method="POST"><?php echo csrf_field();?><input type="hidden" name="action" value="generate_code"><button class="btn btn-primary" <?php echo !$configReady?'disabled':'';?>>Generate Telegram Link Code</button></form><?php endif;?>
<?php endif;?>
</div>
<div class="card"><h2>Approval Flow</h2><ol class="steps"><li>A Branch submits a supply request.</li><li>Telegram shows the request number, Branch, purpose, needed date, and requested items.</li><li>Tap <b>Approve All</b> for a one-tap approval, or <b>Review Items</b> when only some items need to be changed.</li><li>Tap <b>Decline All</b> to reject the whole request, or decline an individual item inside Review Items with its own reason. The Branch receives the exact note.</li><li>Processed or cancelled requests automatically disable old Telegram actions.</li></ol></div>
</div><div>
<div class="card"><h2>Security</h2><p>Only the linked active ADL account can approve or decline. First valid decision wins across Telegram and ORDESK.</p><div class="info"><div class="info-item"><span>ORDESK User</span><b><?php echo telegramAdlLinkH($_SESSION['full_name']??'-');?></b></div><div class="info-item"><span>Email</span><b><?php echo telegramAdlLinkH($_SESSION['email']??'-');?></b></div><div class="info-item"><span>Department</span><b>ADL</b></div><div class="info-item"><span>Bot</span><b><?php echo telegramAdlLinkH($botUsername!==''?'@'.$botUsername:'Not configured');?></b></div></div></div>
</div></div></div>
</body></html>
