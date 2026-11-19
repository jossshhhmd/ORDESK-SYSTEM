<?php
/* V2.717: Protected reference extracted from the supplied latest PDFs. */
function br_checklist_reference() {
    static $loaded = false, $reference = null;
    if (!$loaded) {
        $loaded = true; $path = dirname(__DIR__).'/private_storage/lease_of_contract/reference.json';
        if (!is_file($path)) return null;
        $value = json_decode((string)file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);
        if (($value['schema']??null)!==1 || !isset($value['catalog'],$value['branches']) || !is_array($value['catalog']) || !is_array($value['branches'])) throw new RuntimeException('Checklist reference is invalid.');
        $reference = $value;
    }
    return $reference;
}
function br_extra_ready($db) { return (bool)@mysqli_query($db,'SELECT branch_key,old_type,current_type,old_sqm,current_sqm,old_notes,current_notes,version FROM branch_record_extra_profiles LIMIT 0'); }
function br_reference_defaults($reference) {
    return ['oldType'=>(string)($reference['oldType']??''),'currentType'=>(string)($reference['currentType']??''),'oldSqm'=>(string)($reference['oldSqm']??''),'currentSqm'=>(string)($reference['currentSqm']??''),'oldNotes'=>'','currentNotes'=>'','version'=>0];
}
