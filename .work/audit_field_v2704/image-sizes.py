from PIL import Image
from pathlib import Path
for p in Path('output/playwright/audit-field-v2704').glob('*.png'):
 print(p.name,Image.open(p).size)
