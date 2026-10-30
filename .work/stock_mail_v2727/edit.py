from pathlib import Path
import hashlib, json, shutil

root=Path.cwd()
backup=root/'_codex_backups/V2.727_20261030'
files=['helpers/stock_requests.php','helpers/live_notifications.php','stock_requests.php']
baseline={}
for name in files:
    p=root/name
    target=backup/name
    target.parent.mkdir(parents=True,exist_ok=True)
    if target.exists():
        assert target.read_bytes()==p.read_bytes(), 'Existing backup differs: '+name
    else: shutil.copy2(p,target)
    baseline[name]=hashlib.sha256(p.read_bytes()).hexdigest()
Path('.work/stock_mail_v2727/baseline.json').write_text(json.dumps(baseline,indent=2))

def replace(name, old, new):
    p=root/name
    raw=p.read_bytes()
    newline='\r\n' if b'\r\n' in raw else '\n'
    before=old.replace('\n',newline).encode()
    after=new.replace('\n',newline).encode()
    assert raw.count(before)==1,(name,old[:60],raw.count(before))
    p.write_bytes(raw.replace(before,after))

replace(files[0],"<?php\n", "<?php\nrequire_once __DIR__.'/stock_request_mail.php';\n")
replace(files[0],"            mysqli_commit($conn); return ['id'=>$requestId,'request_no'=>$requestNo,'status'=>$status];\n        } catch(Throwable $e){mysqli_rollback($conn);throw $e;}","            if (!mysqli_commit($conn)) throw new Exception('Unable to commit request.');\n        } catch(Throwable $e){mysqli_rollback($conn);throw $e;}\n        if ($type==='STOCK_REPLENISHMENT') stockreq_notify_manager_email($conn,$requestId,$status);\n        return ['id'=>$requestId,'request_no'=>$requestNo,'status'=>$status];")
replace(files[0],"            mysqli_commit($conn); return $new;\n        }catch(Throwable $e){mysqli_rollback($conn);throw $e;}","            if (!mysqli_commit($conn)) throw new Exception('Unable to commit manager decision.');\n        }catch(Throwable $e){mysqli_rollback($conn);throw $e;}\n        if (in_array($new,['MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED'],true)) stockreq_notify_manager_email($conn,$requestId,$new);\n        return $new;")
replace(files[1],'''            if ($ctx["is_stock"] || $isAdmin) {
                $rows = ordesk_live_rows($conn, "SELECT id,request_no,request_type,branch,status,updated_at FROM stock_requests WHERE''','''            if (($ctx["is_manager"] ?? false) && ordesk_live_table_exists($conn, "stock_request_logs")) {
                $rows = ordesk_live_rows($conn, "SELECT r.id,r.request_no,l.id event_id,l.to_status,l.created_at FROM stock_request_logs l INNER JOIN stock_requests r ON r.id=l.request_id WHERE r.request_type='STOCK_REPLENISHMENT' AND l.action='MANAGER_DECISION' AND l.to_status IN ('MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED') AND l.actor_user_id=? AND l.created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY) ORDER BY l.id DESC LIMIT 50", "i", intval($ctx["user_id"]));
                foreach ($rows as $r) {
                    $partial = $r["to_status"] === "MANAGER_PARTIALLY_APPROVED";
                    ordesk_live_add($items, "STOCKREQ", $r["id"], $r["request_no"], "MANAGER_CONFIRMATION", $r["to_status"], $partial ? "Replenishment partially approved" : "Replenishment approved", $r["request_no"] . " - your approval was saved. Admin Office is next.", "stock_requests.php?mode=manager&request_id=" . intval($r["id"]), "View Request", 60, $r["created_at"], false, "decision:" . intval($r["event_id"]));
                }
            }
            if ($ctx["is_stock"] || $isAdmin) {
                $rows = ordesk_live_rows($conn, "SELECT id,request_no,request_type,branch,status,updated_at FROM stock_requests WHERE''')
replace(files[2],'<!DOCTYPE html>','<!DOCTYPE html>\n<!-- patch-v2.727 -->')
