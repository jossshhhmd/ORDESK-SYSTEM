<?php /* V2.706: the grid and table share server-filtered/paginated employees. */ ?>
<div class="adir-view-switch" role="group" aria-label="Directory View">
 <?php foreach(['grid'=>'Grid View','table'=>'Table View'] as $layout=>$label):?><a class="btn <?=$filters['layout']===$layout?'btn-primary':'btn-light'?>" href="<?=adir_h(adir_url(adir_list_params(array_replace($filters,['layout'=>$layout]),$pageData['page'])))?>" <?=$filters['layout']===$layout?'aria-current="true"':''?>><?=$label?></a><?php endforeach;?>
</div>
<?php if($filters['layout']==='grid'):?>
<div class="adir-profile-grid">
 <?php foreach($rows as $r):$service=adir_tenure_records([$r],adir_today())[0]??null;?>
 <article class="adir-profile-card">
  <div class="adir-profile-top"><span class="adir-avatar" aria-hidden="true"><?=aph_avatar_inner((int)$r['id'],$r['full_name'],adir_initials($r['full_name']))?></span><span class="adir-status adir-status-<?=strtolower($r['status'])?>"><?=adir_h(adir_status_labels()[$r['status']]??$r['status'])?></span></div>
  <div class="adir-profile-identity"><h3><?=adir_h($r['full_name'])?></h3><p><?=adir_h($r['position']?:'Not Assigned')?></p><small>Employee Code <?=adir_h($r['employee_code'])?></small></div>
  <div class="adir-profile-tenure"><span>Employment Duration</span><strong><?=adir_h($service['duration']??'Not available')?></strong></div>
  <div class="adir-profile-actions"><a class="btn btn-primary" data-profile-open href="<?=adir_h(adir_url(['view'=>'details','id'=>(int)$r['id'],'return_context'=>$listQuery]))?>">View Profile</a><a class="btn btn-light" href="<?=adir_h(adir_url(['view'=>'form','id'=>(int)$r['id'],'return_context'=>$listQuery]))?>">Edit</a></div>
 </article>
 <?php endforeach;?>
</div>
<?php endif;?>
