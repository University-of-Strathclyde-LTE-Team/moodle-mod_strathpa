# One grade item per Criterion, combined in the gradebook

**Status:** accepted (2026-12-04, issue #4)

An activity with several Criteria creates one gradebook item per Criterion (`itemnumber` 1–999), plus `itemnumber` 0 for the Overall result. The plugin does not provide a weighting or formula for combining Criteria: teachers combine the per-Criterion items with the gradebook's own tools (category aggregation, calculated items). We chose this to avoid building and supporting a calculation engine, such as peerwork's calculator subplugins, when the gradebook already has one that teachers know.

## Considered options

- **Weighted mean inside the plugin:** too rigid; every institution wants a different formula.
- **Teacher-written formula inside the plugin:** this duplicates the gradebook's calculated items.
- **Pluggable calculators (peerwork):** the most flexible, but the most code to build and maintain.

## Consequences

- **Core needs a mapping class, and ours is deliberately partial.** Core's activity settings form (`course/modlib.php`, `course/moodleform_mod.php`) throws `coding_exception` for any unmapped grade item numbered 1–999. So `\mod_peerassessment\grades\gradeitems` must exist.
  - It implements `itemnumber_mapping`, but returns only `[0 => '']`.
  - It also implements `fieldname_mapping`, returning field names that don't exist (e.g. `gradecat_criterion3`) for items above 0, so modedit skips them.
  - Mapping only item 0 is deliberate. Listing the criterion items would switch every activity's completion form to a multi-item dropdown, and the list would have to be static, without knowing how many Criteria a given activity has. Don't "fix" it by adding them.
- **We manage criterion items' categories and pass grades ourselves,** as `mod_workshop` does in `workshop_grade_item_category_update()`.
- **Each Criterion keeps its item number for life.** It's stored on the Criterion, never changes when Criteria are reordered, and is never reused. Item numbers of 1000 and above are reserved for outcomes.
- **Completion and the activity's ID number stay on item 0,** the Overall result.
