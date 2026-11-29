<?php
// One-time CLI builder (not shipped): turns John's sample AR docx into templates/ar_template.docx with {{TOKENS}}.
// Usage: php build_ar_template.php "<source.docx>" "<output.docx>". The source file is only read.
if (PHP_SAPI !== 'cli') exit(1);
[$src, $out] = [$argv[1] ?? '', $argv[2] ?? ''];
function fail($m) { global $tmp, $z; if ($z instanceof ZipArchive) @$z->close(); if ($tmp && is_file($tmp)) @unlink($tmp); fwrite(STDERR, "FAIL: $m\n"); exit(1); }
if (!is_file($src) || $out === '') fail('usage: php build_ar_template.php <source.docx> <output.docx>');
$tmp = $out . '.tmp';
if (!is_dir(dirname($out)) && !mkdir(dirname($out), 0775, true)) fail('cannot create ' . dirname($out));
if (!copy($src, $tmp)) fail('copy failed');
$z = new ZipArchive();
if ($z->open($tmp) !== true) fail('zip open failed');
$x = $z->getFromName('word/document.xml');
$header1 = $z->getFromName('word/header1.xml');

// Exact <w:t> text => replacement; each source text must occur exactly once.
$map = [
    '2 L.O.G., INC.' => '{{CO_NAME}}',
    '1406 Robinson Equitable Tower' => '{{CO_ADDR1}}',
    'ADB Ave. cor Poveda Road' => '{{CO_ADDR2}}',
    'Ortigas Pasig City' => '{{CO_ADDR3}}',
    'Tel No: 86340097' => '{{CO_TEL}}',
    'TIN: 204-958-529-000' => '{{CO_TIN}}',
    '    AR No: 0003' => '    AR No: {{AR_NO}}',
    'Date: November 24, 2026' => 'Date: {{AR_DATE}}',
    'JENILYN AGACER' => '{{RECEIVED_FROM}}',
    '(Php 1,790.00)' => '{{AMOUNT}}',
    'BPI QRPH / CASH ' => '{{PAY_MODE}}',
    'Reference Number : ' => 'Reference Number : {{REF_NO}}',
    '1.' => '{{I_NO}}',
    '1' => '{{I_QTY}}',
    'PC' => '{{I_UOM}}',
    'E7772 SILVER FULL CZ BUTTERFLY CLIP ON EARRINGS SILVER' => '{{I_DESC}}',
    '1,790.00' => '{{I_PRICE}}',
    '1,790.00 ' => '{{I_TOTAL}}',
    '  1,790.00' => '{{TOTAL}}',
    '  1,598.21' => '{{NET_OF_VAT}}',
    '     191.79' => '{{VAT}}',
    ' 1,790.00' => '{{AMOUNT_DUE}}',
    'By: Gino Layola' => 'By: {{SIGNED_BY}}',
    '           Billing and collection' => '           Billing and collection{{SIGNER_ID}}',
];
$seen = [];
$x = preg_replace_callback('#<w:t(?:\s[^>]*)?>([^<]*)</w:t>#', function ($m) use ($map, &$seen) {
    $t = html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
    if (!array_key_exists($t, $map)) return $m[0];
    $seen[$t] = ($seen[$t] ?? 0) + 1;
    return '<w:t xml:space="preserve">' . htmlspecialchars($map[$t], ENT_XML1, 'UTF-8') . '</w:t>';
}, $x);
foreach ($map as $t => $_) if (($seen[$t] ?? 0) !== 1) fail("text '$t' found " . ($seen[$t] ?? 0) . ' times, expected 1');

// Signature image: drop the run holding <w:drawing>, its rel and media file.
$x = preg_replace('#<w:r(?:\s[^>]*)?>(?:(?!</w:r>).)*?<w:drawing>.*?</w:drawing>.*?</w:r>#s', '', $x, -1, $n);
if ($n !== 1) fail("drawing runs removed: $n, expected 1");
$rels = $z->getFromName('word/_rels/document.xml.rels');
$rels = preg_replace('#<Relationship Id="rId7" [^>]*Target="media/image2\.png"/>#', '', $rels, -1, $n);
if ($n !== 1) fail("rId7 rels removed: $n, expected 1");
if (strpos($x, 'rId7') !== false) fail('rId7 still referenced in document.xml');

// Unwrap the Google Docs contentLocked <w:sdt> around the item table.
$x = preg_replace('#<w:sdt>\s*<w:sdtPr>.*?</w:sdtPr>\s*(?:<w:sdtEndPr\s*/>|<w:sdtEndPr>.*?</w:sdtEndPr>)?\s*<w:sdtContent>#s', '', $x, -1, $n);
if ($n !== 1) fail("sdt open removed: $n, expected 1");
$x = preg_replace('#</w:sdtContent>\s*</w:sdt>#', '', $x, -1, $n);
if ($n !== 1) fail("sdt close removed: $n, expected 1");

$z->addFromString('word/document.xml', $x);
$z->addFromString('word/_rels/document.xml.rels', $rels);
if (!$z->deleteName('word/media/image2.png')) fail('image2.png not deleted');
$ct = $z->getFromName('[Content_Types].xml');
$ct2 = preg_replace('#<Override PartName="/word/media/image2\.png"[^>]*/>#', '', $ct);
if ($ct2 !== $ct) $z->addFromString('[Content_Types].xml', $ct2);
if (!$z->close()) fail('zip write failed');

// Asserts on the written file.
$z = new ZipArchive();
if ($z->open($tmp) !== true) fail('reopen failed');
$x = $z->getFromName('word/document.xml');
preg_match_all('#<w:t(?:\s[^>]*)?>[^<]*</w:t>#', $x, $runs);
if (preg_match('#JENILYN|Gino|0003|1,790#', implode('', $runs[0]))) fail('sample text left in document.xml');
if (substr_count($x, '<w:drawing>') !== 0 || strpos($x, '<w:sdt') !== false) fail('drawing or sdt left');
if ($z->getFromName('word/header1.xml') !== $header1 || $z->locateName('word/media/image1.png') === false || $z->locateName('word/media/image2.png') !== false) fail('header logo changed or image2 left');
if (substr_count($x, '<w:tr ') + substr_count($x, '<w:tr>') !== 2) fail('expected 2 table rows');
preg_match_all('#\{\{[A-Z0-9_]+\}\}#', $x, $all);
preg_match_all('#\{\{[A-Z0-9_]+\}\}#', implode('', $runs[0]), $inT);
if (count($all[0]) !== count($map) || count($all[0]) !== count($inT[0])) fail('token count mismatch: raw ' . count($all[0]) . ', in w:t ' . count($inT[0]));
if (!preg_match('#<w:tr\b(?:(?!</w:tr>).)*\{\{I_NO\}\}(?:(?!</w:tr>).)*\{\{I_TOTAL\}\}.*?</w:tr>#s', $x)) fail('item tokens not in one row');
if (!(new DOMDocument())->loadXML($x)) fail('document.xml is not valid XML');
$z->close();
if (is_file($out) && !unlink($out)) fail('cannot replace output');
if (!rename($tmp, $out)) fail('rename failed');
echo "OK: $out (" . count($all[0]) . " tokens)\n";
