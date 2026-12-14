<?php
require __DIR__ . '/inc/bootstrap.php';
require_login(['donor']);
page_header('Impact Summary');
?>
<p class="muted">Totals only. No names or details of any child are shown.</p>
<div class="grid">
  <div class="stat"><div class="num"><?= (int)db_val('SELECT COALESCE(SUM(is_present),0) FROM session_attendance') ?></div><div>Total meals served</div></div>
  <div class="stat"><div class="num"><?= (int)db_val("SELECT COUNT(*) FROM feeding_sessions WHERE status = 'completed'") ?></div><div>Feeding sessions held</div></div>
  <div class="stat"><div class="num"><?= (int)db_val("SELECT COUNT(*) FROM donations WHERE status = 'verified'") ?></div><div>Verified donations received</div></div>
  <div class="stat"><div class="num"><?= (int)db_val("SELECT COUNT(*) FROM volunteers WHERE application_status = 'approved'") ?></div><div>Approved volunteers</div></div>
</div>
<?php page_footer();
