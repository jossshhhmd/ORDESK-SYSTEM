<?php
/* Included only after authorized Barcode Request details. */
$feedbackReady=bfi_ready($conn);
$taskRows=bfi_tasks_readable($conn)?bfi_optional_rows($conn,'SELECT * FROM barcode_feedback WHERE request_id=?','i',(int)$selectedBarcode['id']):null;
$feedback=$taskRows[0]??null;
$missingState=$feedback?null:bfi_missing_status($conn,(int)$selectedBarcode['id']);
if($taskRows===null && !bfi_tasks_absent($conn)) $missingState='SETUP_PENDING';
$submissions=$feedback?bfi_optional_rows($conn,'SELECT * FROM barcode_feedback_submissions WHERE request_id=? ORDER BY id DESC','i',(int)$selectedBarcode['id']):null;
$reviews=$feedback?bfi_optional_rows($conn,'SELECT * FROM barcode_feedback_reviews WHERE request_id=? ORDER BY id','i',(int)$selectedBarcode['id']):null;
$reviewsBySubmission=[]; foreach($reviews??[] as $review) $reviewsBySubmission[$review['submission_id']]=$review;
// Same read-only guard as bfi_projection: approved progress outranks a stale stored task.
if($feedback && $reviews!==null) {
    $approvedQty=0; foreach($reviews as $review) if($review['decision']==='APPROVE') $approvedQty=max($approvedQty,(int)$review['verified_qty']);
    $approvedQty=min((int)$feedback['sent_qty'],$approvedQty);
    if($approvedQty>(int)$feedback['verified_qty']) {
        $feedback['verified_qty']=$approvedQty;
        if(!in_array($feedback['status'],['FOR_REVIEW','NEEDS_UPDATE'],true)) $feedback['status']=bfi_status_for($approvedQty,$feedback['sent_qty']);
    }
}
if($submissions!==null) foreach($submissions as &$submissionRow) {
    $review=$reviewsBySubmission[$submissionRow['id']]??[];
    $submissionRow+=['decision'=>$review['decision']??null,'reason'=>$review['reason']??null,'approved_qty'=>$review['verified_qty']??null,
        'reviewer_name'=>$review['actor_name']??null,'reviewer_email'=>$review['actor_email']??null,
        'reviewer_actor_id'=>$review['admin_actor_id']??0,'reviewer_actor_email'=>$review['admin_actor_email']??'',
        'reviewed_at'=>$review['created_at']??null];
}
unset($submissionRow);
$photoRows=$feedback?bfi_optional_rows($conn,'SELECT p.* FROM barcode_feedback_photos p JOIN barcode_feedback_submissions s ON s.id=p.submission_id WHERE s.request_id=? ORDER BY p.id','i',(int)$selectedBarcode['id']):null;
$latest=$submissions[0]??null;
$photos=[]; foreach($photoRows??[] as $photo) $photos[$photo['submission_id']][]=$photo;
$feedbackActionsReady=$feedbackReady && $submissions!==null && $reviews!==null && $photoRows!==null;
$canSendFeedback=$feedbackActionsReady && bfi_can_submit($selectedBarcode) && in_array($feedback['status']??'', ['AWAITING_FEEDBACK','NEEDS_UPDATE','PARTIALLY_INSTALLED'],true);
$uploadProblem=$canSendFeedback?bfi_upload_problem():null;
$draft=$_SESSION['barcode_feedback_draft'][(int)$selectedBarcode['id']]??[];
if (empty($_SERVER['HTTP_X_ORDESK_LIVE_PAGE'])) unset($_SESSION['barcode_feedback_draft'][(int)$selectedBarcode['id']]);
?>
<!-- patch-v2.700 -->
<!-- patch-v2.708 -->
<section class="barcode-process bfi-panel" id="installation-feedback" aria-labelledby="bfi-title">
  <div class="barcode-head"><h3 id="bfi-title">Installation Feedback</h3><?php if($feedback || $missingState): $displayState=$feedback['status']??$missingState; ?><span class="badge <?php echo $displayState==='COMPLETED'?'green':($displayState==='NEEDS_UPDATE'?'red':'orange'); ?>"><?php echo barcode_h(bfi_label($displayState)); ?></span><?php endif; ?></div>
<?php if(!$feedback): ?>
  <p class="muted" role="status"><?php echo barcode_h($missingState==='LEGACY'?'This receipt predates installation feedback.':($selectedBarcode['status']!=='RECEIVED'?'Available after the destination branch receives the pouch.':(!$feedbackReady?bfi_setup_message():($missingState==='RECEIPT_REVIEW'?(bfi_can_review()?'Receipt review: this request\'s branch receipt or dispatched pouch contents do not match, so installation feedback has not started. Check the pouch receipt and contents, then use Re-check Receipt; it shows the exact mismatch if one remains.':'Your pouch receipt is saved. Installation feedback for this request is waiting for Stock Control to review the receipt; no action is needed from the branch now.'):($missingState==='AWAITING_FEEDBACK'?'Your pouch is received. Open installation feedback using the recorded receipt.':bfi_setup_message()))))); ?></p>
  <?php $bfiRecheck=$missingState==='RECEIPT_REVIEW' && bfi_can_review(); /* V2.708: same verified recovery, Stock Control only. */ ?>
  <?php if($feedbackReady && $selectedBarcode['status']==='RECEIVED' && ($missingState==='AWAITING_FEEDBACK' && (bfi_can_submit($selectedBarcode) || bfi_can_review()) || $bfiRecheck)): ?>
  <form method="post" data-bfi-form>
    <?php echo csrf_field(); ?>
    <input type="hidden" name="action" value="barcode_feedback_retry">
    <input type="hidden" name="barcode_id" value="<?php echo (int)$selectedBarcode['id']; ?>">
    <div class="bfi-message" role="status" aria-live="polite"></div>
    <div class="actions"><button class="btn btn-primary" type="submit"><?php echo $bfiRecheck?'Re-check Receipt':'Open Feedback'; ?></button></div>
  </form>
  <?php endif; ?>
<?php else: ?>
  <?php if(!$feedbackActionsReady): ?><p class="muted" role="status"><?php echo barcode_h(bfi_setup_message()); ?> Available history is shown below.</p><?php elseif($uploadProblem): ?><p class="muted" role="status"><?php echo barcode_h($uploadProblem); ?> Your pouch receipt is already recorded.</p><?php endif; ?>
  <div class="bfi-totals">
    <div><span>Sent Quantity</span><strong><?php echo (int)$feedback['sent_qty']; ?></strong></div>
    <div><span>Branch-reported Installed</span><strong><?php echo $latest?(int)$latest['installed_qty']:'—'; ?></strong></div>
    <div><span>Verified Installed</span><strong><?php echo (int)$feedback['verified_qty']; ?></strong></div>
    <div><span>Pending Verification</span><strong><?php echo (int)$feedback['sent_qty']-(int)$feedback['verified_qty']; ?></strong></div>
  </div>
  <?php if($feedback['status']==='FOR_REVIEW'): ?><p class="muted">Latest report is awaiting Stock Control review.</p><?php endif; ?>
  <?php if($feedback['status']==='NEEDS_UPDATE' && $latest): ?><div class="barcode-correction-alert"><b>Update Requested</b><?php echo nl2br(barcode_h($latest['reason']??'')); ?></div><?php endif; ?>
  <?php if($canSendFeedback && !$uploadProblem): $limits=bfi_limits(); ?>
  <form method="post" enctype="multipart/form-data" data-bfi-form id="bfi-submit">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="action" value="barcode_feedback_submit">
    <input type="hidden" name="barcode_id" value="<?php echo (int)$selectedBarcode['id']; ?>">
    <input type="hidden" name="feedback_token" value="<?php echo bin2hex(random_bytes(32)); ?>">
    <input type="hidden" name="feedback_version" value="<?php echo (int)$feedback['version']; ?>">
    <div class="form-grid">
      <div class="field"><label for="bfi-qty">Installed Quantity</label><input class="control" type="number" id="bfi-qty" name="installed_qty" value="<?php echo (int)$feedback['sent_qty']; ?>" readonly aria-readonly="true" aria-describedby="bfi-qty-help"><span class="mini" id="bfi-qty-help">Locked to the quantity sent to your branch.</span></div>
      <div class="field"><label for="bfi-photos">Installation Photos</label><input class="control" type="file" id="bfi-photos" name="installation_photos[]" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" multiple aria-describedby="bfi-photo-help" data-file-limit="<?php echo $limits['file']; ?>" data-total-limit="<?php echo $limits['total']; ?>" data-count-limit="<?php echo $limits['count']; ?>"><span class="mini" id="bfi-photo-help">JPG/JPEG, PNG or WEBP · Up to <?php echo $limits['count']; ?> photos · <?php echo round($limits['file']/1048576,2); ?> MiB each · <?php echo round($limits['total']/1048576,2); ?> MiB combined. At least 1 photo is required; one clear photo showing all the installed items is enough.</span></div>
      <div class="field full bfi-selected" hidden><span class="mini" data-bfi-photo-summary aria-live="polite"></span><div class="bfi-photos" data-bfi-previews aria-label="Selected installation photos"></div></div>
      <div class="field full"><label for="bfi-remarks">Remarks</label><textarea class="control textarea" id="bfi-remarks" name="feedback_remarks" maxlength="2000" placeholder="Identify the items/batch shown, remaining labels and any issues."><?php echo barcode_h($draft['feedback_remarks']??($latest['remarks']??'')); ?></textarea><span class="mini">Optional: describe the items or batch shown in the photos.</span></div>
    </div>
    <div class="bfi-message" role="status" aria-live="polite"></div>
    <div class="actions"><button class="btn btn-primary" type="submit"><?php echo $latest?'Update Feedback':'Submit Feedback'; ?></button></div>
  </form>
  <?php endif; ?>
  <?php if($feedbackActionsReady && bfi_can_review() && $feedback['status']==='FOR_REVIEW' && $latest): ?>
  <form method="post" data-bfi-form id="bfi-review">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="barcode_id" value="<?php echo (int)$selectedBarcode['id']; ?>">
    <input type="hidden" name="submission_id" value="<?php echo (int)$latest['id']; ?>">
    <input type="hidden" name="feedback_version" value="<?php echo (int)$feedback['version']; ?>">
    <input type="hidden" name="feedback_token" value="<?php echo bin2hex(random_bytes(32)); ?>">
    <div class="field"><label for="bfi-reason">Review Remarks / Reason for Update</label><textarea class="control textarea" id="bfi-reason" name="review_reason" maxlength="2000"><?php echo barcode_h($draft['review_reason']??''); ?></textarea><span class="mini">A reason is required when requesting an update.</span></div>
    <div class="bfi-message" role="status" aria-live="polite"></div>
    <?php $noNewQty=(int)$latest['installed_qty']<=(int)$feedback['verified_qty']; ?>
    <?php if($noNewQty): ?><p class="muted">No new installed quantity. Use Request Update.</p><?php endif; ?>
    <div class="actions"><?php if(!$noNewQty): ?><button class="btn btn-success" name="action" value="barcode_feedback_approve">Approve Feedback</button><?php endif; ?><button class="btn btn-light btn-correction" name="action" value="barcode_feedback_update">Request Update</button></div>
  </form>
  <?php endif; ?>
  <!-- patch-v2.701-admin-approval-impersonation -->
  <h4>Submission &amp; Review History</h4>
  <?php if($submissions!==null && !$submissions): ?><p class="muted">No installation feedback submitted yet.</p><?php endif; ?>
  <div class="bfi-history">
  <?php foreach($submissions??[] as $i=>$submission): ?>
    <details class="bfi-revision" id="bfi-revision-<?php echo (int)$submission['id']; ?>" <?php echo $i===0?'open':''; ?>>
      <summary>Report <?php echo count($submissions)-$i; ?> · <?php echo (int)$submission['installed_qty']; ?> installed · <?php echo barcode_h($reviews===null?'Review Unavailable':($submission['decision']==='APPROVE'?'Approved':($submission['decision']==='REQUEST_UPDATE'?'Update Requested':'For Review'))); ?></summary>
      <p class="mini">Submitted <?php echo barcode_h(srp_date($submission['created_at'])); ?> · <?php echo barcode_h($submission['actor_name']?:$submission['actor_email']); ?></p>
      <?php if($submission['remarks']!==''): ?><p class="bfi-remarks"><?php echo nl2br(barcode_h($submission['remarks'])); ?></p><?php endif; ?>
      <div class="bfi-photos"><?php foreach($photos[$submission['id']]??[] as $photo): $photoUrl='barcode_feedback_photo.php?id='.(int)$photo['id']; ?><a href="<?php echo $photoUrl; ?>" target="_blank" rel="noopener"><img src="<?php echo $photoUrl; ?>" alt="<?php echo barcode_h($photo['original_name']); ?>" loading="lazy"><span><?php echo barcode_h($photo['original_name']); ?></span></a><?php endforeach; ?></div>
      <?php if($submission['decision']): ?><div class="bfi-review-result"><b><?php echo $submission['decision']==='APPROVE'?'Approved · '.(int)$submission['approved_qty'].' verified':'Update Requested'; ?></b><p class="mini"><?php echo barcode_h(srp_date($submission['reviewed_at'])); ?> · <?php if($submission['reviewer_actor_id']): ?><?php echo barcode_h($submission['reviewer_actor_email']); ?> (ID <?php echo (int)$submission['reviewer_actor_id']; ?>) acting as <?php endif; ?><?php echo barcode_h($submission['reviewer_name']?:$submission['reviewer_email']); ?></p><?php if($submission['reason']!==''): ?><p class="bfi-remarks"><?php echo nl2br(barcode_h($submission['reason'])); ?></p><?php endif; ?></div><?php endif; ?>
    </details>
  <?php endforeach; ?>
  </div>
<?php endif; ?>
</section>
