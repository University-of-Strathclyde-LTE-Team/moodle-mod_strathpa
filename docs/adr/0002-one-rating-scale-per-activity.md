# One Rating scale per activity, not per Criterion

**Status:** accepted (2026-12-04, issue #4)

All Criteria in an activity share one Rating scale, the existing activity-level `peerassessment.ratingscale` setting. Criteria have no scale of their own. This differs from mod_peerwork, where each criterion has its own scale. We chose it to keep the implementation simple, and because almost all real use is a single 1–5 Likert-style points range.

## Consequences

- **The Overall result is a plain mean** of Criterion results, with no normalisation between scales.
- **Every grade item shares one configuration.** Item 0 and each criterion item get the same `grademax`/`scaleid`, and the activity's standard grade setting defines it.
- **Upgrade is simple:** an existing activity's scale stays where it is.
- **The Rating scale can never be changed while Ratings exist,** not even by an Unlock. Ratings stored against one scale can't be meaningfully converted to another. The teacher must delete all Submissions first.
- **Per-Criterion scales would be a breaking change if anyone asks for them later.** They would need a schema change, a normalisation rule for the Overall result, and separate configuration for each grade item.
