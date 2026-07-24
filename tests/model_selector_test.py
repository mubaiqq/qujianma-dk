#!/usr/bin/env python3
from pathlib import Path
js=Path('/home/ubuntu/express-pickup/assets/js/app.js').read_text()
html=Path('/home/ubuntu/express-pickup/index.php').read_text()
checks={
 'one model field exists':'id="modelField"' in js,
 'input converts to select in place':'replaceModelFieldWithSelect(field,models' in js,
 'no duplicate model field':'id="modelSelect"' not in js,
 'new asset cache version':'APP_ASSET_VERSION' in html,
}
failed=[name for name,ok in checks.items() if not ok]
for name,ok in checks.items():print(('PASS ' if ok else 'FAIL ')+name)
raise SystemExit(1 if failed else 0)
