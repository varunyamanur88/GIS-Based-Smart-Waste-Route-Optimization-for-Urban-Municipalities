<?php
/*
 * includes/footer.php — bottom of every admin page.
 * Pages can set $page_scripts = ['assets/js/xyz.js'] to load their own script.
 */
?>
  </main>
</div>

<!-- Confirmation box used by every Delete button -->
<dialog id="confirmDialog" class="dialog">
  <form method="dialog">
    <h2>Are you sure?</h2>
    <p class="dialog-msg"></p>
    <div class="dialog-actions">
      <button value="cancel" class="btn btn-ghost">Cancel</button>
      <button value="ok" class="btn btn-danger">Yes, delete</button>
    </div>
  </form>
</dialog>

<script src="assets/vendor/leaflet/leaflet.js"></script>
<script src="assets/js/app.js"></script>
<?php foreach ((isset($page_scripts) ? $page_scripts : []) as $src): ?>
<script src="<?= e($src) ?>"></script>
<?php endforeach; ?>
</body>
</html>
