<nav class="programm__months" aria-label="Monatsnavigation">
  <?php foreach ($navigation as $index => $item): ?>
    <?php if ($index === 1): ?>
      <span class="programm__month-label"><?= esc($monthLabel($month)) ?></span>
    <?php endif ?>
    <?php if ($item['month']): ?>
      <a href="<?= esc($programmeUrl . '?monat=' . $item['month'], 'attr') ?>" aria-label="<?= esc($monthLabel($item['month']), 'attr') ?>"><?= $item['arrow'] ?></a>
    <?php else: ?>
      <span aria-hidden="true"></span>
    <?php endif ?>
  <?php endforeach ?>
</nav>
