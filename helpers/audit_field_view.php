<?php /* V2.705: useful state even if the field asset never starts. */
$afInitial=null;$afInitialError='';
try { af_require_schema($conn);$afInitial=af_list($conn,[]); }
catch(Throwable $e){error_log('ORDESK initial field schedule: '.$e->getMessage());$afInitialError=$e->getCode()===503?$e->getMessage():'Schedules could not be loaded. Please retry or contact your '.fcal_profile()['label'].' Coordinator.';}
?>
<!-- patch-v2.705 -->
<section class="af-app" id="afApp" data-schedule="<?php echo max(0,(int)($_GET['assignment'] ?? 0)); ?>">
    <header class="af-heading"><div><p class="af-eyebrow"><?php echo acal_h(strtoupper(fcal_profile()["label"])); ?> FIELD OPERATIONS</p><h1>My Summary Schedule</h1><p>Your assignments and individual field progress.</p></div>
        <button class="btn af-refresh" type="button" data-af-refresh>Refresh</button></header>
    <p class="af-notice" title="Activity Completed does not close the report.">Field activity and report progress are tracked separately · Times in Asia/Manila</p>
    <div data-af-message role="status" aria-live="polite"></div>
    <div data-af-list aria-busy="false">
    <?php if($afInitialError!==''):?><p class="af-error" role="alert"><?=acal_h($afInitialError)?></p><a class="btn" href="<?php echo fcal_profile()['route']; ?>?view=mine">Retry</a>
    <?php elseif($afInitial['mapping_required']):?><p class="af-empty">Your account is not yet linked. Please contact your <?php echo fcal_profile()['label']; ?> Coordinator or System Administrator.</p>
    <?php else:?>
    <?php foreach(['today'=>"Today's Assignments",'upcoming'=>'Upcoming Assignments','previous'=>'Previous Assignments'] as $group=>$title):$afGroup=$afInitial['groups'][$group];?>
        <section><h2><?=acal_h($title)?> (<?=(int)$afGroup['total']?>)</h2><div class="af-grid">
        <?php if(!$afGroup['rows']):?><p class="af-empty">No <?=acal_h($group)?> assignments.</p><?php endif;?>
        <?php foreach($afGroup['rows'] as $r):?><a class="af-card" href="<?php echo fcal_profile()['route']; ?>?view=mine&amp;assignment=<?=(int)$r['id']?>" data-af-open="<?=(int)$r['id']?>"><span class="af-muted"><?=acal_h($r['date']?:'Date not set')?><?=($r['end_date']&&$r['end_date']!==$r['date'])?' to '.acal_h($r['end_date']):''?></span><strong><?=acal_h($r['branch_name']?:$r['branch_code'])?></strong><p><?=acal_h($r['branch_code'].' · '.$r['company'])?></p><span class="af-status"><?=acal_h(af_labels()[$r['activity']])?></span><p>Report: <?=acal_h($r['report_status'])?></p><?php if($r['instruction']):?><p style="white-space:pre-wrap;overflow-wrap:anywhere"><strong>Your work instructions:</strong> <?=acal_h($r['instruction']['remarks'])?></p><?php endif;?><span>Open assignment and teammates →</span></a><?php endforeach;?>
        </div></section>
    <?php endforeach; ?>
        <?php if (!empty($afInitial['dailyNotice'])): ?><p class="af-notice" role="status"><?=acal_h($afInitial['dailyNotice'])?></p><?php endif; ?>
        <section aria-label="My daily activities"><h2>Daily activities · <?=acal_h(date('F Y'))?></h2>
            <?php if (empty($afInitial['activities'])): ?><p class="af-empty">No daily activities this month.</p><?php endif; ?>
            <?php foreach ($afInitial['activities'] ?? [] as $activity): ?>
                <details class="af-card"><summary><?=acal_h($activity['date'].' · '.$activity['text'])?></summary>
                    <p class="af-muted">Daily activity · <?=acal_h($activity['staff_name'])?></p>
                    <p style="white-space:pre-wrap"><?=acal_h($activity['text'])?></p><?php if($activity['instruction']??null):?><p><?=acal_h($activity['instruction']['section'])?></p><p style="white-space:pre-wrap;overflow-wrap:anywhere"><?=acal_h($activity['instruction']['remarks'])?></p><?php endif;?>
                    <p class="af-muted">Original staff: <?=acal_h($activity['source_staff_name'])?></p>
                    <p class="af-muted"><?=acal_h($activity['source_label']??implode(' · ',array_filter([$activity['source_sheet'],$activity['source_cell']])))?></p>
                </details>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
    </div>
    <?php /* V2.863: My Transpo, read-only, own releases only (af_identity). */ $afPerson = af_identity($conn); if ($afPerson): ?>
    <section class="af-transpo" aria-labelledby="af-transpo-title"><h2 id="af-transpo-title">My Transpo</h2>
    <?php if (!atr_ready($conn)): ?><p class="af-empty">Not available yet.</p>
    <?php else: try { $afWeeks = atr_staff_weeks($conn, (int) $afPerson['id']); $afWeeksError = ''; } catch (Throwable $e) { error_log('ORDESK my transpo: ' . $e->getMessage()); $afWeeks = []; $afWeeksError = 'Your transpo could not be loaded. Please retry.'; } ?>
        <?php if ($afWeeksError !== ''): ?><p class="af-error" role="alert"><?=acal_h($afWeeksError)?></p>
        <?php elseif (!$afWeeks): ?><p class="af-empty">No transpo releases yet.</p>
        <?php else: ?><div class="atr-table-wrap"><table class="atr-table"><thead><tr><th scope="col">Week</th><th scope="col">Status</th><th scope="col" class="num">Advance</th><th scope="col" class="num">Liquidated</th><th scope="col" class="num">To return / Additional</th><th scope="col">Files</th></tr></thead><tbody>
        <?php foreach ($afWeeks as $w): $t = $w['totals']; $done = in_array($w['status'], ['LIQUIDATED', 'SETTLED'], true); ?>
            <tr><td data-label="Week"><?=acal_h(date('M j', strtotime($w['week_start'])).' - '.date('M j, Y', strtotime($w['week_end'])))?></td>
                <td data-label="Status"><span class="atr-status atr-<?=acal_h(strtolower($w['status']))?>"><?=acal_h(atr_statuses()[$w['status']] ?? $w['status'])?></span></td>
                <td data-label="Advance" class="num"><?=acal_h(atr_money($t['advance']))?></td>
                <td data-label="Liquidated" class="num"><?=$done ? acal_h(atr_money($t['actual'])) : '-'?></td>
                <td data-label="To return / Additional" class="num"><?=$done ? acal_h($t['kind'] === 'EVEN' ? 'Even' : ($t['kind'] === 'RETURN' ? 'To return ' : 'Additional ').atr_money(abs((int) $t['balance']))) : '-'?></td>
                <td data-label="Files"><?php if (empty($w['files'])): ?>-<?php else: foreach ($w['files'] as $file): ?><a href="<?php echo fcal_profile()['route']; ?>?action=transpo_file&amp;id=<?=(int) $file['id']?>"><?=acal_h($file['original_name'])?></a><br><?php endforeach; endif; ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    <?php endif; ?>
    </section>
    <?php endif; ?>
    <noscript><p class="af-notice">Enable JavaScript to open assignment details and update field activity.</p></noscript>
    <section data-af-detail hidden tabindex="-1" aria-label="Assignment details"></section>
    <?php if (af_coordinator()): ?>
    <details class="af-diagnostics"><summary>Account mapping attention</summary><div data-af-diagnostics>Loading account checks…</div>
        <a class="btn" href="<?php echo fcal_profile()['team_route']; ?>#staff-account-linking">Staff Account Linking</a></details>
    <?php endif; ?>
</section>
