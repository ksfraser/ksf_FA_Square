# UAT-SQ-003 — Idempotent export / duplicate variation cleanup / photos

**Environment:** FA sandbox on port 8090 (configured), Square sandbox.

## Cases
1. **Price change no duplicate**: export item, change FA price, re-export -> same Square item/variation updated, no new variation.
2. **Duplicate variation cleanup**: item with >1 variation -> warning shown; run with cleanup enabled -> extras removed, mapped/first remains.
3. **Image no-dup**: item with existing Square images -> rerun export with Upload Images -> skipped; force reupload removes old and uploads current local files.
4. **Missing photo report**: item without `company/images/{stock_id}.jpg` -> appears in missing-photo report.
5. **Regression**: normal item export still creates/updates item, price, inventory, token mapping.
