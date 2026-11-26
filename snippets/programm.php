<?php
$preview = $preview ?? false;
['events' => $events, 'available' => $available, 'now' => $now] = $programmePage->programme();
$today = $now->format('Y-m-d');
$monthNames = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
$weekdays = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
$programmeUrl = $programmePage->url();
$monthLabel = static fn ($value, $withYear = true) => $monthNames[(int)substr($value, 5) - 1] . ($withYear ? ' ' . substr($value, 0, 4) : '');

if ($preview) {
    $events = array_slice(array_filter($events, static fn ($event) => $event['start'] >= $now), 0, 3);
} else {
    $filterOptions = [
        'premieren' => ['Premieren', 0],
        'restkarten' => ['Restkarten', 1],
        'schauspiel' => ['Schauspiel', 1],
        'tanz' => ['Tanz', 1],
        'konzert' => ['Konzert', 1],
        'oper' => ['Oper', 1],
        'just' => ['JUST', 2],
        'grosses-haus' => ['Großes Haus', 2],
        'kleines-haus' => ['Kleines Haus', 2],
        'u17' => ['U17', 2],
        'kakadu-bar' => ['Kakadu Bar', 2],
    ];
    $requestedFilters = get('filter', []);
    $filters = is_array($requestedFilters)
        ? array_values(array_intersect(array_keys($filterOptions), array_filter($requestedFilters, 'is_string')))
        : [];
    $requestedStage = get('filterstufe', '0');
    $filterStage = in_array($requestedStage, ['0', '1', '2'], true) ? (int)$requestedStage : 0;
    $months = [$now->format('Y-m') => []];
    foreach ($events as $event) {
        $months[$event['start']->format('Y-m')][] = $event;
    }
    $keys = array_keys($months);
    $requested = get('monat');
    $month = is_string($requested) && isset($months[$requested]) ? $requested : $keys[0];
    $position = array_search($month, $keys, true);
    $events = $months[$month];
    $genreFilters = array_intersect($filters, ['schauspiel', 'tanz', 'konzert', 'oper', 'just']);
    $venues = [
        'grosses-haus' => ['Großes Haus'],
        'kleines-haus' => ['Kleines Haus'],
        'u17' => ['U17'],
        'kakadu-bar' => ['Kakadu Bar', 'Zum grünen Kakadu'],
    ];
    $venueFilters = array_intersect_key($venues, array_flip($filters));
    $selectedVenues = $venueFilters ? array_merge(...array_values($venueFilters)) : [];
    $events = array_values(array_filter($events, static fn ($event) =>
        (!in_array('premieren', $filters, true) || in_array('premiere', $event['event_status'], true))
        && (!in_array('restkarten', $filters, true) || $event['status'] === 'Letzte Tickets')
        && (!$genreFilters || in_array($event['genre_group'], $genreFilters, true))
        && (!$selectedVenues || in_array($event['venue'], $selectedVenues, true))
    ));
    $navigation = [
        ['month' => $keys[$position - 1] ?? null, 'arrow' => '←'],
        ['month' => $keys[$position + 1] ?? null, 'arrow' => '→'],
    ];
}

$days = [];
foreach ($events as $index => $event) {
    $days[$preview ? $index : $event['start']->format('Y-m-d')][] = $event;
}
?>
<section class="programm<?= $preview ? ' programm--preview' : '' ?>" aria-labelledby="programm-heading">
  <?php if ($preview): ?>
    <h2 class="programm__heading" id="programm-heading">Kommende Aufführungen</h2>
  <?php else: ?>
    <h1 class="programm__heading" id="programm-heading"><?= $programmePage->title()->html() ?></h1>
    <?php snippet('programm-month', compact('navigation', 'month', 'monthLabel', 'programmeUrl', 'filters', 'filterStage')) ?>
    <form class="programm__filters" action="<?= esc($programmeUrl, 'attr') ?>" method="get" aria-label="Spielplan filtern" data-programme-filters>
      <input type="hidden" name="monat" value="<?= esc($month, 'attr') ?>">
      <input type="hidden" name="filterstufe" value="<?= $filterStage ?>">
      <button class="programm__filter" type="button" disabled title="Datumsfilter folgt">Datum</button>
      <?php foreach ($filterOptions as $value => [$label, $level]): ?>
        <label class="programm__filter" data-filter-level="<?= $level ?>">
          <input type="checkbox" name="filter[]" value="<?= esc($value, 'attr') ?>"<?= in_array($value, $filters, true) ? ' checked' : '' ?>>
          <span><?= esc($label) ?></span>
        </label>
      <?php endforeach ?>
      <button class="programm__filter programm__filter--icon" type="button" data-filter-more aria-label="Weitere Filter anzeigen">
        <?php for ($i = 0; $i < 3; $i++): ?>
          <img src="<?= esc(url('assets/images/filter_dot_for_more_button.svg'), 'attr') ?>" width="6" height="6" alt="">
        <?php endfor ?>
      </button>
      <button class="programm__filter programm__filter--icon" type="button" data-filter-close aria-label="Filtermenü zuklappen">
        <?= svg('assets/images/filter_close_button.svg') ?>
      </button>
      <button class="programm__filter programm__filter--apply" type="submit">Filter anwenden</button>
    </form>
    <p class="programm__empty" data-programme-status role="status" hidden></p>
    <div data-programme-results>
  <?php endif ?>

  <?php if (!$available || !$events): ?>
    <p class="programm__empty"><?= !$available ? 'Der Spielplan ist derzeit nicht verfügbar.' : (!$preview && $filters ? 'Keine Aufführungen für diese Filter gefunden.' : 'Keine Aufführungen geplant.') ?></p>
  <?php else: ?>
    <ul class="programm__days" role="list">
      <?php foreach ($days as $performances): ?>
        <?php $day = $performances[0]['start'] ?>
        <li class="programm__day">
          <time class="programm__date" datetime="<?= $day->format('Y-m-d') ?>">
            <span><?= $day->format('Y-m-d') === $today ? 'Heute' : $weekdays[(int)$day->format('N') - 1] ?></span>
            <span class="programm__date-number"><?= $day->format('j') ?><span class="programm__date-month"><?= $day->format('.n.') ?></span></span>
          </time>
          <ul class="programm__performances" role="list">
            <?php foreach ($performances as $event): ?>
              <?php
              $tags = [];
              $statusLabels = [
                  'premiere' => 'Premiere',
                  'wiederaufnahme' => 'Wiederaufnahme',
                  'zum-letzten-mal-in-dieser-spielzeit' => 'Zum letzten Mal in dieser Spielzeit',
                  'zum-letzten-mal' => 'Zum letzten Mal',
                  'faellt-aus' => 'Fällt aus',
                  'abgesagt' => 'Abgesagt',
                  'festival' => 'Festival',
              ];
              foreach ($event['event_status'] as $status) {
                  if (isset($statusLabels[$status])) {
                      $tags[$status] = $statusLabels[$status];
                  }
              }
              ?>
              <li class="programm__event"<?= !$preview ? ' id="' . esc($event['anchor'], 'attr') . '"' : '' ?>>
                <h3 class="programm__title">
                  <?php if ($event['url']): ?>
                    <a href="<?= esc($event['url'], 'attr') ?>"><?= esc($event['title']) ?></a>
                  <?php else: ?>
                    <?= esc($event['title']) ?>
                  <?php endif ?>
                </h3>
                <div class="programm__event-info">
                  <?php if ($event['venue'] !== ''): ?>
                    <span class="programm__venue"><?= esc($event['venue']) ?></span>
                  <?php endif ?>
                  <div class="programm__details">
                    <time datetime="<?= $event['start']->format(DATE_ATOM) ?>"><?= $event['start']->format('H:i') ?></time>
                    <?php if ($event['genre'] !== ''): ?>
                      <span class="programm__genre"><span aria-hidden="true">→</span> <?= esc($event['genre']) ?></span>
                    <?php endif ?>
                  </div>
                </div>
                <?php if ($tags || $event['ticket'] || $event['status'] !== ''): ?>
                  <?php $lowTickets = $event['ticket'] && $event['status'] === 'Letzte Tickets' ?>
                  <div class="programm__tickets">
                    <?php if ($tags): ?>
                      <div class="programm__tags">
                        <?php foreach ($tags as $type => $label): ?>
                          <span class="programm__tag programm__tag--<?= esc($type, 'attr') ?>"><?= esc($label) ?></span>
                        <?php endforeach ?>
                      </div>
                    <?php endif ?>
                    <?php if ($event['ticket']): ?>
                      <?php $ticketLabel = $lowTickets ? 'Letzte Tickets' : 'Tickets' ?>
                      <a<?= $lowTickets ? ' class="programm__ticket--low"' : '' ?> href="<?= esc($event['ticket'], 'attr') ?>" aria-label="<?= esc($ticketLabel . ': ' . $event['title'] . ' am ' . $event['start']->format('d.m.Y, H:i'), 'attr') ?>"><?= $ticketLabel ?></a>
                    <?php endif ?>
                    <?php if ($event['status'] !== '' && !$lowTickets): ?>
                      <span class="programm__status<?= $event['status'] === 'Ausverkauft' ? ' programm__status--sold-out' : '' ?>"><?= esc($event['status']) ?></span>
                    <?php endif ?>
                  </div>
                <?php endif ?>
              </li>
            <?php endforeach ?>
          </ul>
        </li>
      <?php endforeach ?>
    </ul>
  <?php endif ?>

  <?php if ($preview): ?>
    <div class="programm__more"><a class="button button--primary" href="<?= esc($programmeUrl, 'attr') ?>">Zum Spielplan</a></div>
  <?php elseif ($events && count($keys) > 1): ?>
    <?php snippet('programm-month', compact('navigation', 'month', 'monthLabel', 'programmeUrl', 'filters', 'filterStage')) ?>
  <?php endif ?>
  <?php if (!$preview): ?>
    </div>
  <?php endif ?>
</section>
