
<?php
$deMonths = [
    1 => t('stm.date.month.january', 'Januar'), t('stm.date.month.february', 'Februar'), t('stm.date.month.march', 'März'), t('stm.date.month.april', 'April'), t('stm.date.month.may', 'Mai'), t('stm.date.month.june', 'Juni'),
    t('stm.date.month.july', 'Juli'), t('stm.date.month.august', 'August'), t('stm.date.month.september', 'September'), t('stm.date.month.october', 'Oktober'), t('stm.date.month.november', 'November'), t('stm.date.month.december', 'Dezember'),
];

$upcomingEvents = $page->children()
    ->sortBy('date', 'asc')
    ->filter(fn ($e) => ($ts = $e->date()->toDate()) && date('Y-m-d', $ts) >= date('Y-m-d'));

$castRows = [];
foreach ($page->besetzung()->toStructure() as $entry) {
    $castId = $entry->theasoftcast()->value() ?? '';
    $cast = $castId !== '' ? ($page->theasoftCast()[$castId] ?? null) : null;
    $row = [
        'role' => $entry->rolle()->isNotEmpty() ? $entry->rolle()->value() : ($cast['role'] ?? ''),
        'person' => $entry->darsteller()->isNotEmpty()
            ? $entry->darsteller()->value()
            : ($cast['person'] ?? ($castId !== '' ? strtr(t('stm.arrangement.castUnavailable', 'Theasoft-Zuordnung nicht verfügbar ({id})'), ['{id}' => $castId]) : '')),
    ];
    if ($row['role'] !== '' || $row['person'] !== '') {
        $castRows[] = $row;
    }
}
$castRows = $castRows ?: $page->theasoftPublicCast();
$genre = $page->displayGenre();
$description = $page->displayDescriptionHtml();
?>
<?php snippet('layout', slots: true) ?>
<?php slot('header') ?>
  <div class="arrangement-desktop-header"><?php snippet('header') ?></div>
<?php endslot() ?>
<?php slot() ?>

<article class="arrangement">

  <?php snippet('arrangement-stage', ['arrangement' => $page]) ?>
  <?php snippet('arrangement-mobile', ['arrangement' => $page, 'castRows' => $castRows]) ?>

  <div class="arrangement-desktop-content">
  <header class="arrangement__header">
    <h1 class="arrangement__title"><?= $page->title()->html() ?></h1>
    <?php if ($genre !== ''): ?>
      <p class="arrangement__genre"><?= esc($genre) ?></p>
    <?php endif ?>
  </header>

  <div class="arrangement__columns">

    <!-- ── Left column: editorial content ─────────────────────── -->
    <div class="arrangement__main">

      <?php if ($page->descriptionTeaser()->isNotEmpty() || $description !== ''): ?>
        <section class="arrangement__section">
          <h2><?= esc(t('stm.arrangement.description', 'Beschreibung')) ?></h2>
          <?php if ($page->descriptionTeaser()->isNotEmpty()): ?>
            <?= $page->descriptionTeaser()->kt() ?>
          <?php endif ?>
          <?= $description ?>
        </section>
      <?php endif ?>

      <?php if ($castRows !== []): ?>
        <section class="arrangement__section">
          <h2><?= esc(t('stm.arrangement.cast', 'Besetzung')) ?></h2>
          <dl class="arrangement__cast">
            <?php foreach ($castRows as $castRow): ?>
              <div class="arrangement__cast__row">
                <dt><?= esc($castRow['role']) ?></dt>
                <dd><?= esc($castRow['person']) ?></dd>
              </div>
            <?php endforeach ?>
          </dl>
        </section>
      <?php endif ?>

      <?php if ($page->credits()->isNotEmpty()): ?>
        <section class="arrangement__section">
          <h2><?= esc(t('stm.arrangement.credits', 'Credits')) ?></h2>
          <?= $page->credits()->kt() ?>
        </section>
      <?php endif ?>

    </div>

    <?= esc($page->writer()) ?>

    <!-- ── Right column: upcoming dates ───────────────────────── -->
    <aside class="arrangement__sidebar">

      <h2><?= esc(t('stm.programme.dates', 'Termine')) ?></h2>

      <?php if ($upcomingEvents->isEmpty()): ?>
        <p class="arrangement__no-dates"><?= esc(t('stm.arrangement.noDates', 'Derzeit keine Termine geplant.')) ?></p>
      <?php else: ?>
        <ul class="arrangement__dates">
          <?php foreach ($upcomingEvents as $event): ?>
            <?php
              $kapazitaet   = (int) $event->kapazitaet()->value();
              $freieplaetze = (int) $event->freieplaetze()->value();
              $apiStatus    = (int) $event->apistatus()->value();

              if ($apiStatus === 0 || $freieplaetze === 0) {
                  $ticketStatus = 'sold-out';
              } elseif ($apiStatus === 1 || ($kapazitaet > 0 && $freieplaetze / $kapazitaet < 0.1)) {
                  $ticketStatus = 'low';
              } else {
                  $ticketStatus = 'available';
              }
            ?>
            <li class="arrangement__date arrangement__date--<?= $ticketStatus ?>">
              <?php $ts = $event->date()->toDate(); ?>
              <div class="arrangement__date__info">
                <span class="arrangement__date__day">
                  <?= $ts ? esc(date('j', $ts) . '. ' . $deMonths[(int)date('n', $ts)] . ' ' . date('Y', $ts)) : '' ?>
                </span>
                <span class="arrangement__date__time">
                  <?= esc(strtr(t('stm.programme.time', '{time} Uhr'), ['{time}' => $event->time()->value()])) ?>
                </span>
                <?php if ($event->einlass()->isNotEmpty()): ?>
                  <span class="arrangement__date__einlass">
                    <?= esc(strtr(t('stm.programme.admissionTime', 'Einlass: {time} Uhr'), ['{time}' => $event->einlass()->value()])) ?>
                  </span>
                <?php endif ?>
                <span class="arrangement__date__venue">
                  <?= $event->spielort()->html() ?>
                </span>
              </div>

              <div class="arrangement__date__ticket">
                <?php if ($ticketStatus === 'sold-out'): ?>
                  <span class="arrangement__badge arrangement__badge--sold-out"><?= esc(t('stm.programme.soldOut', 'Ausverkauft')) ?></span>
                <?php elseif ($ticketStatus === 'low'): ?>
                  <span class="arrangement__badge arrangement__badge--low"><?= esc(t('stm.programme.lastTickets', 'Letzte Tickets')) ?></span>
                <?php endif ?>

                <?php if ($event->ticketlink()->isNotEmpty() && $ticketStatus !== 'sold-out'): ?>
                  <a
                    href="<?= $event->ticketlink()->html() ?>"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="arrangement__ticket-btn"
                  ><?= esc(t('stm.programme.tickets', 'Tickets')) ?></a>
                <?php endif ?>
              </div>
            </li>
          <?php endforeach ?>
        </ul>
      <?php endif ?>

    </aside>

  </div>
  </div>

</article>

<?php endslot() ?>
<?php endsnippet() ?>
