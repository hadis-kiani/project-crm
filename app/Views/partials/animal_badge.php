<?php /** Expects $animal. Unvisited = dashed amber card + amber badge (Phase 2, RQ-CU-03). */ ?>
<?php if (!empty($animal['has_completed_visit'])): ?>
  <span class="badge badge-visited">✓ ویزیت‌شده</span>
<?php else: ?>
  <span class="badge badge-unvisited">● ویزیت‌نشده</span>
<?php endif; ?>
