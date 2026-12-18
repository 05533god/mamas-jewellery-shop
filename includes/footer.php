    </main>
    <?php
      $footerLeft  = setting('footer_left_text');
      $footerRight = setting('footer_right_text');
    ?>
    <?php if ($footerLeft !== '' || $footerRight !== ''): ?>
    <footer class="mjs-footer py-3 px-4 text-center text-md-start d-flex flex-column flex-md-row justify-content-between align-items-center small no-print">
      <span><?php if ($footerLeft !== ''): ?>&copy; <?= date('Y') ?> <strong><?= e($footerLeft) ?></strong><?php endif; ?></span>
      <?php if ($footerRight !== ''): ?><span><?= e($footerRight) ?></span><?php endif; ?>
    </footer>
    <?php endif; ?>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
<script src="<?= e(url('assets/js/pwa.js')) ?>"></script>
</body>
</html>
