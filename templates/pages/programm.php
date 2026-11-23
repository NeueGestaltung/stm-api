<?php snippet('layout', slots: true) ?>

<?php slot() ?>
  <?php snippet('programm', ['programmePage' => $page]) ?>
<?php endslot() ?>
