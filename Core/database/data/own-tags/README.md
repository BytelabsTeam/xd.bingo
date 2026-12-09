# Own tags starter dataset — Iranian Gen Z (2026)

Curated Persian tag catalog for the admin-curated `own_tags` feature (see
[app/Models/OwnTag.php](../../../app/Models/OwnTag.php) and
[app/Services/OwnTags/OwnTagCatalogService.php](../../../app/Services/OwnTags/OwnTagCatalogService.php)).

## What this is

Curated tags per collectable `TagType` category (`Appearance`, `Personality`, `Habits`,
`Lifestyle`, `Interests`, `Values` — `Behavior` is AI-only and excluded), written in
Persian and tailored for Iranian dating-app users in the Gen Z cohort (roughly ages
15–25 in 2026): modern, respectful, dating-app-appropriate phrasing covering gaming,
streaming, K-pop/K-drama, cafe culture, fitness, university/freelance life, football
fandom, anime, minimalism, etc. No alcohol/drugs, explicit/sexual content, or
political/religious content.

**Appearance** tags are organized into facet **groups** (`group_slug`) such as
`height`, `eye_color`, `hair`, `style`. Groups are seeded in DB as `own_tag_groups`
(selection mode single/multi, min/max, optional gender visibility). Non-Appearance
categories remain flat (no `group_slug`).

Only the canonical Persian `name` is provided — non-Persian display names are not
needed here. When a row is imported, the existing `own_tags` pipeline creates/links a
`Tag` and dispatches `TranslateTagJob` to auto-generate other locale translations, the
same as any other admin-created own tag.

## Files

| File | Contents |
|------|----------|
| `appearance.json` | Appearance rows with `group_slug` |
| `personality.json` | Personality (flat) |
| `habits.json` | Habits (flat) |
| `lifestyle.json` | Lifestyle (flat) |
| `interests.json` | Interests (flat) |
| `values.json` | Values (flat) |
| `all.json` | All rows merged, for a single one-shot import |

Each file is already in the exact shape the admin bulk-import endpoint expects:

```json
{
  "rows": [
    {
      "name": "قد بلند",
      "category": "Appearance",
      "group_slug": "height",
      "is_active": true,
      "sort_order": 10
    }
  ]
}
```

`group_slug` is optional for non-Appearance categories. For Appearance, every active
row should include a valid slug that exists in `own_tag_groups` (run migrations first).

`sort_order` increments by 10 within each category, leaving room to insert new tags
later without renumbering everything. All rows default to `is_active: true`.

## How to import

### Recommended (local / fresh DB)

After migrations, seed loads the full catalog automatically:

```bash
php artisan migrate --seed
# or only the catalog:
php artisan db:seed --class=OwnTagsSeeder
```

[`OwnTagsSeeder`](../../../database/seeders/OwnTagsSeeder.php) seeds `own_tag_groups`, then upserts
`database/data/own-tags/all.json` via `OwnTagCatalogService::bulkUpsert` (idempotent).

### Admin UI (optional / production top-up)

1. Ensure `own_tag_groups` migration has run (groups seeded automatically).
2. Open the admin panel → **تگ‌های خودی** (Own Tags).
3. Click **ورود گروهی** (bulk import).
4. Pick one of these files (or paste its contents) — the dialog accepts `.json`
   directly.
5. Review the parsed row count, then submit. Rows are upserted by
   `(category, name_normalized)`, so re-importing is safe and idempotent.
   When `group_slug` is present it is applied; when omitted, existing `group_id` is kept on update.

No backend or frontend code changes are required beyond the groups feature itself —
this dataset uses the bulk-import feature (`POST /api/admin/own-tags/bulk`,
[AdminOwnTagBulkRequest](../../../app/Http/Requests/Api/Admin/AdminOwnTagBulkRequest.php)).

## Regenerating / editing

Keep names unique per category after trimming + lowercasing (matches
`OwnTagCatalogService::bulkUpsert()` / `TagService::normalizeName()` normalization) and
≤100 characters (`AdminOwnTagBulkRequest` validation). The dataset is covered by
[tests/Feature/Profile/OwnTagsStarterPackDatasetTest.php](../../../tests/Feature/Profile/OwnTagsStarterPackDatasetTest.php),
which fails if a duplicate or oversized name is introduced. Appearance rows must include
a known `group_slug`.
