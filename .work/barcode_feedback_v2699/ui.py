from pathlib import Path
for name in ['stock_requests.php','pouch_delivery.php']:
 p=Path(name); b=p.read_bytes(); b=b.replace(b'<!-- patch-v2.698 -->',b'<!-- patch-v2.699 -->'); p.write_bytes(b)
p=Path('pouch_delivery.php'); b=p.read_bytes(); b=b.replace(b'This pouch has installation feedback. Archive it to retain its receipt and photos.',b'Feedback retention could not be cleared for deletion. Keep this pouch or archive it to preserve its receipt and evidence.'); b=b.replace(b'Pouches with installation feedback must be retained. Archive this pouch instead.',b'Feedback retention could not be cleared for deletion. Keep this pouch or archive it instead.'); p.write_bytes(b)
