<?php
/* PATCH 363: Unified MIS User Control landing page — account control + workspace troubleshooting. */
/* PATCH 362: Shared User Workspace Control for System Admin + authorized MIS Support. */
/* PATCH 254: Clean System Admin User Control — click a user and open their real workspace. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/admin_user_control.php';
ordesk_require_login();
if (!ordesk_workspace_access_actor_allowed()) {
    ordesk_forbidden('Only System Admin or authorized MIS Support can open User Workspace Control.');
}
ordesk_admin_control_ensure_tables($conn);
$isSystemAdminViewer = ordesk_is_admin();
$isMisViewer = !$isSystemAdminViewer && function_exists('ordesk_is_mis_team') && ordesk_is_mis_team();
$workspaceActorLabel = $isSystemAdminViewer ? 'System Admin' : 'MIS Support';
$canOpenAccountControl = $isSystemAdminViewer || (function_exists('ordesk_can_access_module') && ordesk_can_access_module('USER_CONTROL'));
$canManageAccountControl = $isSystemAdminViewer || (function_exists('ordesk_can_manage_module') && ordesk_can_manage_module('USER_CONTROL'));

function acu_h($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function acu_role($role){$r=strtoupper(trim((string)$role));$m=['ADMIN'=>'System Admin','RETAIL'=>'Branch User','STOCK_CONTROL'=>'Stock Control','STOCK_CONTROL_VIEWER'=>'Stock Control — Reports Only','CEO'=>'CEO','MANAGER'=>'Manager','TC'=>'Team Coordinator','STAFF'=>'Staff','HR'=>'HR'];return $m[$r]??ucwords(strtolower(str_replace('_',' ',$r)));}
function acu_workspace($u){$r=strtoupper((string)($u['role']??''));$d=strtoupper((string)($u['department']??''));$b=strtoupper((string)($u['branch']??''));$s=strtoupper((string)($u['sc_tag']??''));if($r==='ADMIN')return'System Admin';if($r==='CEO')return'CEO • Executive';if($r==='RETAIL')return $b?($b==='SWASIA'?'SW Asia':$b):'Branch';if($r==='STOCK_CONTROL')return 'Stock Management'.($s?' • '.$s:'');if($r==='STOCK_CONTROL_VIEWER')return'Stock Management • Reports Only';return $d?:'Department';}
function acu_initials($name){$parts=preg_split('/\s+/',trim((string)$name));$v='';foreach(array_slice($parts,0,2) as $p){if($p!=='')$v.=strtoupper(substr($p,0,1));}return $v?:'U';}
function acu_stmt_rows_safe($conn,$sql,$types='',$params=[]){$rows=[];$stmt=@mysqli_prepare($conn,$sql);if(!$stmt)return null;if($types!=='' && !@mysqli_stmt_bind_param($stmt,$types,...$params)){mysqli_stmt_close($stmt);return null;}if(!@mysqli_stmt_execute($stmt)){mysqli_stmt_close($stmt);return null;}$r=@mysqli_stmt_get_result($stmt);while($r&&($row=mysqli_fetch_assoc($r)))$rows[]=$row;mysqli_stmt_close($stmt);return$rows;}

$success=(string)($_SESSION['admin_control_success']??'');
$error=(string)($_SESSION['admin_control_error']??'');
unset($_SESSION['admin_control_success'],$_SESSION['admin_control_error']);

$search=trim((string)($_GET['search']??''));
$roleFilter=strtoupper(trim((string)($_GET['role']??'')));
$statusFilter=strtoupper(trim((string)($_GET['status']??'')));
$workspaceFilter=strtoupper(trim((string)($_GET['workspace']??'')));

$allUsers=acu_stmt_rows_safe($conn,"SELECT id,full_name,email,role,department,branch,sc_tag,status,created_at,updated_at FROM users ORDER BY full_name ASC") ?: [];
$total=count($allUsers);$active=0;$inactive=0;$needs=0;$never=0;
foreach($allUsers as &$au){$au['_warnings']=ordesk_admin_user_warnings($au);if(strtoupper((string)$au['status'])==='ACTIVE')$active++;else$inactive++;if($au['_warnings'])$needs++;}unset($au);

$loginAvailable=ordesk_admin_control_table_exists($conn,'login_attempts')
    && ordesk_admin_control_column_exists($conn,'login_attempts','email')
    && ordesk_admin_control_column_exists($conn,'login_attempts','successful')
    && ordesk_admin_control_column_exists($conn,'login_attempts','attempted_at');
$sessionAvailable=ordesk_admin_control_table_exists($conn,'ordesk_session_registry');

if($loginAvailable){
    $r=@mysqli_query($conn,"SELECT COUNT(*) total FROM users u WHERE NOT EXISTS (SELECT 1 FROM login_attempts l WHERE LOWER(l.email)=LOWER(u.email) AND l.successful=1)");
    $never=intval(($r&&($x=mysqli_fetch_assoc($r)))?$x['total']:0);
}

$where=[];$types='';$params=[];
if($search!==''){$where[]='(u.full_name LIKE ? OR u.email LIKE ? OR u.department LIKE ? OR u.branch LIKE ? OR u.sc_tag LIKE ?)';$q='%'.$search.'%';$types.='sssss';array_push($params,$q,$q,$q,$q,$q);}
if($roleFilter!==''){$where[]='UPPER(u.role)=?';$types.='s';$params[]=$roleFilter;}
if($statusFilter!==''){$where[]='UPPER(u.status)=?';$types.='s';$params[]=$statusFilter;}
if($workspaceFilter!==''){$where[]='(UPPER(u.department)=? OR UPPER(u.branch)=? OR UPPER(u.sc_tag)=?)';$types.='sss';array_push($params,$workspaceFilter,$workspaceFilter,$workspaceFilter);}

$loginSelect=$loginAvailable?"(SELECT MAX(l.attempted_at) FROM login_attempts l WHERE LOWER(l.email)=LOWER(u.email) AND l.successful=1) AS last_login":"NULL AS last_login";
$lastSeenSelect=$sessionAvailable?"(SELECT MAX(s.last_seen_at) FROM ordesk_session_registry s WHERE s.user_id=u.id AND s.revoked_at IS NULL AND s.actor_admin_id IS NULL) AS last_seen":"NULL AS last_seen";
$activeSessionSelect=$sessionAvailable?"(SELECT COUNT(*) FROM ordesk_session_registry s WHERE s.user_id=u.id AND s.revoked_at IS NULL AND s.actor_admin_id IS NULL AND s.last_seen_at>=DATE_SUB(NOW(),INTERVAL 15 MINUTE)) AS active_sessions":"0 AS active_sessions";
$sql="SELECT u.id,u.full_name,u.email,u.role,u.department,u.branch,u.sc_tag,u.status,u.created_at,u.updated_at,$loginSelect,$lastSeenSelect,$activeSessionSelect FROM users u".($where?' WHERE '.implode(' AND ',$where):'')." ORDER BY FIELD(UPPER(u.status),'ACTIVE','INACTIVE'),u.full_name ASC";
$users=acu_stmt_rows_safe($conn,$sql,$types,$params);
$directoryFallback=false;
if($users===null){
    $directoryFallback=true;
    $simple="SELECT u.id,u.full_name,u.email,u.role,u.department,u.branch,u.sc_tag,u.status,u.created_at,u.updated_at,NULL AS last_login,NULL AS last_seen,0 AS active_sessions FROM users u".($where?' WHERE '.implode(' AND ',$where):'')." ORDER BY FIELD(UPPER(u.status),'ACTIVE','INACTIVE'),u.full_name ASC";
    $users=acu_stmt_rows_safe($conn,$simple,$types,$params) ?: [];
}

$recentAdmin=[];
if(ordesk_admin_control_table_exists($conn,'ordesk_admin_mode_audit')){
    $recentAdmin=acu_stmt_rows_safe($conn,"SELECT admin_email,target_email,action,details,created_at FROM ordesk_admin_mode_audit ORDER BY id DESC LIMIT 8") ?: [];
}

$workspaceOptions=['EXECUTIVE','MIS','BILLING','STOCK MANAGEMENT','ADMIN OFFICE','ADL','PMMD','HR','ONLINE','AUDIT','CREATIVES / MARKETING','OFAR','OGAL','OMEG','ORMI','OMOA','OBIC','SWASIA'];
$roleOptions=['ADMIN','CEO','MANAGER','TC','STAFF','HR','STOCK_CONTROL','STOCK_CONTROL_VIEWER','RETAIL']; // V2.686: TC = Team Coordinator
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?php echo $isSystemAdminViewer ? 'Admin User Control' : 'MIS User Control'; ?> | ORDESK</title><link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608"><link rel="icon" type="image/png" sizes="48x48" href="assets/favicon-48x48.png?v=20260608"><link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png?v=20260608"><link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16x16.png?v=20260608"><link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=20260608">
<!-- patch-v2.686 --><!-- patch-v2.705 -->
<link rel="stylesheet" href="assets/ordesk-ui.css?v=20260813-254">
<link rel="stylesheet" href="assets/ordesk-admin-control.css?v=20260813-254">
</head>
<body>
<?php include __DIR__.'/sidebar.php'; ?>
<main class="admin-control-main">
    <header class="ac-head">
        <div class="ac-title-wrap">
            <h1><?php echo $isSystemAdminViewer ? 'Admin User Control' : 'MIS User Control'; ?></h1>
            <p>Open user workspaces for troubleshooting<?php echo $canOpenAccountControl ? ' or continue to account management from the same User Control workspace' : ''; ?>. Every workspace access is audited.</p>
        </div>
        <div class="ac-toolbar">
            <span class="ac-env <?php echo ordesk_is_production()?'live':'local'; ?>"><i></i><?php echo ordesk_is_production()?'LIVE SYSTEM':'LOCAL TEST'; ?></span>
            <?php if($canOpenAccountControl): ?>
            <a class="ac-btn" href="users.php"><?php echo $canManageAccountControl ? 'Manage Accounts' : 'View Accounts'; ?></a>
            <?php if($isSystemAdminViewer && empty($_SESSION['ordesk_admin_actor']) && empty($_SESSION['ordesk_admin_mode'])): ?><a class="ac-btn" href="audit_team.php#staff-account-linking">Staff Account Linking</a><?php endif; ?>
            <?php endif; ?>
            <?php if($isSystemAdminViewer): ?>
            <a class="ac-btn primary" href="users.php#add-user">+ Add User</a>
            <?php endif; ?>
        </div>
    </header>

    <?php if($success):?><div class="ac-alert success"><?php echo acu_h($success);?></div><?php endif;?>
    <?php if($error):?><div class="ac-alert error"><?php echo acu_h($error);?></div><?php endif;?>
    <?php if($directoryFallback):?><div class="ac-alert info">User accounts loaded using safe compatibility mode. Login/session activity may be unavailable, but account access remains available.</div><?php endif;?>

    <section class="ac-kpis">
        <div class="ac-kpi"><div class="label">Total Users</div><div class="value"><?php echo $total;?></div><div class="hint">All ORDESK accounts</div></div>
        <div class="ac-kpi"><div class="label">Active Users</div><div class="value"><?php echo $active;?></div><div class="hint"><?php echo $inactive;?> inactive</div></div>
        <div class="ac-kpi <?php echo $needs>0?'warn':'';?>"><div class="label">Needs Attention</div><div class="value"><?php echo $needs;?></div><div class="hint">Account setup flags</div></div>
        <div class="ac-kpi"><div class="label">Never Logged In</div><div class="value"><?php echo $loginAvailable?$never:'—';?></div><div class="hint"><?php echo $loginAvailable?'Onboarding check':'Login history unavailable';?></div></div>
    </section>

    <section class="ac-card ac-directory-card">
        <div class="ac-card-head">
            <div><h2>User Directory</h2><p>Open a workspace without the user's password. Your <?php echo acu_h($workspaceActorLabel); ?> session stays available for one-click return.</p></div>
            <span class="ac-count"><?php echo count($users);?> shown</span>
        </div>
        <div class="ac-card-body ac-filter-body">
            <form class="ac-filter" method="get">
                <div class="ac-field search"><label>Search</label><input name="search" value="<?php echo acu_h($search);?>" placeholder="Name, email, branch, department, SC tag"></div>
                <div class="ac-field"><label>Role</label><select name="role"><option value="">All Roles</option><?php foreach($roleOptions as $r):?><option value="<?php echo acu_h($r);?>" <?php echo $roleFilter===$r?'selected':'';?>><?php echo acu_h(acu_role($r));?></option><?php endforeach;?></select></div>
                <div class="ac-field"><label>Workspace</label><select name="workspace"><option value="">All Workspaces</option><?php foreach($workspaceOptions as $w):?><option value="<?php echo acu_h($w);?>" <?php echo $workspaceFilter===$w?'selected':'';?>><?php echo acu_h($w==='SWASIA'?'SW Asia':$w);?></option><?php endforeach;?></select></div>
                <div class="ac-field"><label>Status</label><select name="status"><option value="">All Status</option><option value="ACTIVE" <?php echo $statusFilter==='ACTIVE'?'selected':'';?>>Active</option><option value="INACTIVE" <?php echo $statusFilter==='INACTIVE'?'selected':'';?>>Inactive</option></select></div>
                <div class="ac-filter-actions"><button class="ac-btn primary" type="submit">Apply</button><?php if($search!==''||$roleFilter!==''||$workspaceFilter!==''||$statusFilter!==''):?><a class="ac-btn" href="admin_users_control.php">Clear</a><?php endif;?></div>
            </form>
        </div>

        <div class="ac-table-wrap">
            <table class="ac-table">
                <colgroup><col class="col-user"><col class="col-role"><col class="col-workspace"><col class="col-status"><col class="col-activity"><col class="col-action"></colgroup>
                <thead><tr><th>User</th><th>Role</th><th>Workspace</th><th>Status</th><th>Last Activity</th><th class="right">Action</th></tr></thead>
                <tbody>
                <?php if(!$users):?>
                    <tr><td colspan="6" class="ac-empty"><?php echo $total>0?'No users match the current filters.':'No user accounts found.';?></td></tr>
                <?php endif;?>
                <?php foreach($users as $u):
                    $uid=intval($u['id']);
                    $isAdmin=strtoupper((string)$u['role'])==='ADMIN';
                    $isActive=strtoupper((string)$u['status'])==='ACTIVE';
                    $isSelf=$uid===intval($_SESSION['user_id']??0);
                    $canOpen=$isActive&&!$isAdmin&&!$isSelf;
                    $warn=ordesk_admin_user_warnings($u);
                    $formId='openWorkspace'.$uid;
                    $activity='Never logged in';
                    if(intval($u['active_sessions']??0)>0)$activity='Online now';
                    elseif(!empty($u['last_login']))$activity=date('M j, g:i A',strtotime($u['last_login']));
                    elseif(!empty($u['last_seen']))$activity=date('M j, g:i A',strtotime($u['last_seen']));
                    elseif(!$loginAvailable)$activity='Activity unavailable';
                ?>
                    <tr class="ac-user-row <?php echo $canOpen?'is-openable':'';?>" <?php echo $canOpen?'data-open-form="'.acu_h($formId).'" tabindex="0" role="button" aria-label="Open '.acu_h($u['full_name']).' workspace"':'';?>>
                        <td><div class="ac-user"><div class="ac-avatar"><?php echo acu_h(acu_initials($u['full_name']));?></div><div class="ac-user-copy"><div class="ac-user-name" title="<?php echo acu_h($u['full_name']);?>"><?php echo acu_h($u['full_name']);?></div><div class="ac-user-email" title="<?php echo acu_h($u['email']);?>"><?php echo acu_h($u['email']);?></div></div></div></td>
                        <td><span class="ac-badge blue" title="<?php echo acu_h(acu_role($u['role']));?>"><?php echo acu_h(acu_role($u['role']));?></span></td>
                        <td><span class="ac-workspace" title="<?php echo acu_h(acu_workspace($u));?>"><?php echo acu_h(acu_workspace($u));?></span></td>
                        <td><div class="ac-status-line"><?php if($isActive):?><span class="ac-badge green">Active</span><?php else:?><span class="ac-badge gray">Inactive</span><?php endif;?><?php if($warn&&$isActive):?><span class="ac-badge orange" title="<?php echo acu_h(implode(', ',$warn));?>"><?php echo count($warn);?> issue<?php echo count($warn)>1?'s':'';?></span><?php endif;?></div></td>
                        <td><span class="ac-activity <?php echo intval($u['active_sessions']??0)>0?'online':'';?>"><?php echo acu_h($activity);?></span></td>
                        <td class="right">
                            <?php if($canOpen):?>
                                <form id="<?php echo acu_h($formId);?>" method="post" action="admin_user_mode.php" class="ac-inline-form"><?php echo csrf_field();?><input type="hidden" name="action" value="open_workspace"><input type="hidden" name="user_id" value="<?php echo $uid;?>"><button class="ac-open-btn" type="submit" aria-label="Open user workspace">Open</button></form>
                            <?php elseif($isAdmin):?><span class="ac-lock-note">Protected admin account</span><?php elseif($isSelf):?><span class="ac-lock-note">Current account</span><?php elseif($isSystemAdminViewer):?><a class="ac-link" href="users.php?search=<?php echo rawurlencode((string)$u['email']);?>#user-list">Activate first</a><?php else:?><span class="ac-lock-note">Inactive</span><?php endif;?>
                        </td>
                    </tr>
                <?php endforeach;?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="ac-card ac-recent-card">
        <div class="ac-card-head"><div><h2>Recent Workspace Access</h2><p>Tracks audited troubleshooting access by System Admin and MIS Support.</p></div><?php if($isSystemAdminViewer): ?><a class="ac-link" href="activity_logs.php">Full History</a><?php endif; ?></div>
        <div class="ac-card-body ac-recent-list">
            <?php if(!$recentAdmin):?><div class="ac-empty compact">No workspace access recorded yet.</div><?php endif;?>
            <?php foreach($recentAdmin as $a):?><div class="ac-recent-row"><div><b><?php echo acu_h(($a['action']==='OPEN_WORKSPACE'?'Opened workspace':($a['action']==='RETURN_ADMIN'?'Returned from workspace':$a['action'])).' • '.($a['target_email']?:'System'));?></b><span><?php echo acu_h(($a['admin_email']?:'Support actor').' • '.($a['details']?:'Workspace access activity.'));?></span></div><time><?php echo acu_h(date('M j, g:i A',strtotime($a['created_at'])));?></time></div><?php endforeach;?>
        </div>
    </section>
</main>
<script>
(function(){
    function submitRow(row){
        var id=row.getAttribute('data-open-form');
        var form=id?document.getElementById(id):null;
        if(form) form.requestSubmit ? form.requestSubmit() : form.submit();
    }
    document.querySelectorAll('.ac-user-row[data-open-form]').forEach(function(row){
        row.addEventListener('click',function(e){if(e.target.closest('button,a,input,select,form'))return;submitRow(row);});
        row.addEventListener('keydown',function(e){if(e.key==='Enter'||e.key===' '){e.preventDefault();submitRow(row);}});
    });
})();
</script>
</body>
</html>
