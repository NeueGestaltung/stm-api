<nav class="programm__months" aria-label="<?= esc(t('stm.programme.monthNavigation', 'Monatsnavigation')) ?>">
  <?php $monthName = $monthLabel($month, false) ?>
  <?php foreach ($navigation as $index => $item): ?>
    <?php if ($index === 1): ?>
      <span class="programm__month-label<?= strlen($monthName) > 5 ? ' programm__month-label--long' : '' ?>"><?= esc($monthName) ?></span>
    <?php endif ?>
    <?php if ($item['month']): ?>
      <?php $query = ['monat' => $item['month']] + ($filters ? ['filter' => $filters] : []) + ($filterStage ? ['filterstufe' => $filterStage] : []) ?>
      <a class="<?= $index === 0 ? 'programm__months-previous' : 'programm__months-next' ?>" href="<?= esc($programmeUrl . '?' . http_build_query($query), 'attr') ?>" aria-label="<?= esc($monthLabel($item['month']), 'attr') ?>">
        <img src="<?= esc(url('assets/images/programme_arrow_right.svg'), 'attr') ?>" width="70" height="58" alt="">
      </a>
    <?php else: ?>
      <span aria-hidden="true"></span>
    <?php endif ?>
  <?php endforeach ?>
</nav>
