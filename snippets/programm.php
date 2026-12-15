<?php
$preview = $preview ?? false;
$arrangementMode = isset($arrangement);
['events' => $events, 'available' => $available, 'now' => $now] = $programmePage->programme();
$today = $now->format('Y-m-d');
$monthNames = [t('stm.date.month.january', 'Januar'), t('stm.date.month.february', 'Februar'), t('stm.date.month.march', 'März'), t('stm.date.month.april', 'April'), t('stm.date.month.may', 'Mai'), t('stm.date.month.june', 'Juni'), t('stm.date.month.july', 'Juli'), t('stm.date.month.august', 'August'), t('stm.date.month.september', 'September'), t('stm.date.month.october', 'Oktober'), t('stm.date.month.november', 'November'), t('stm.date.month.december', 'Dezember')];
$weekdays = [t('stm.date.weekday.mondayShort', 'Mo'), t('stm.date.weekday.tuesdayShort', 'Di'), t('stm.date.weekday.wednesdayShort', 'Mi'), t('stm.date.weekday.thursdayShort', 'Do'), t('stm.date.weekday.fridayShort', 'Fr'), t('stm.date.weekday.saturdayShort', 'Sa'), t('stm.date.weekday.sundayShort', 'So')];
$programmeUrl = $programmePage->url();
$monthLabel = static fn ($value, $withYear = true) => $monthNames[(int)substr($value, 5) - 1] . ($withYear ? ' ' . substr($value, 0, 4) : '');

if ($arrangementMode) {
    $events = array_values(array_filter($events, static fn ($event) => $event['url'] === $arrangement->url()));
} elseif ($preview) {
    $selectedUrls = isset($selectedArrangements)
        ? array_map(static fn ($page) => $page->url(), $selectedArrangements->values())
        : null;
    $events = array_slice(array_filter($events, static fn ($event) =>
        $event['start'] >= $now && ($selectedUrls === null || in_array($event['url'], $selectedUrls, true))
    ), 0, $previewLimit ?? 3);
} else {
    $filterOptions = [
        'premieren' => [t('stm.programme.filter.premieres', 'Premieren'), 0],
        'restkarten' => [t('stm.programme.filter.remainingTickets', 'Restkarten'), 1],
        'schauspiel' => [t('stm.genre.drama', 'Schauspiel'), 1],
        'tanz' => [t('stm.genre.dance', 'Tanz'), 1],
        'konzert' => [t('stm.genre.concert', 'Konzert'), 1],
        'oper' => [t('stm.genre.opera', 'Oper'), 1],
        'just' => ['JUST', 2],
        'grosses-haus' => [t('stm.programme.venue.large', 'Großes Haus'), 2],
        'kleines-haus' => [t('stm.programme.venue.small', 'Kleines Haus'), 2],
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
    $genreFilters = array_intersect($filters, ['schauspiel', 'tanz', 'konzert', 'oper', 'just']);
    $venues = [
        'grosses-haus' => ['Großes Haus'],
        'kleines-haus' => ['Kleines Haus'],
        'u17' => ['U17'],
        'kakadu-bar' => ['Kakadu Bar', 'Zum grünen Kakadu'],
    ];
    $venueFilters = array_intersect_key($venues, array_flip($filters));
    $selectedVenues = $venueFilters ? array_merge(...array_values($venueFilters)) : [];
    $matchesFilters = static fn ($event) =>
        (!in_array('premieren', $filters, true) || in_array('premiere', $event['event_status'], true))
        && (!in_array('restkarten', $filters, true) || $event['status'] === 'Letzte Tickets')
        && (!$genreFilters || in_array($event['genre_group'], $genreFilters, true))
        && (!$selectedVenues || in_array($event['venue'], $selectedVenues, true));
    $calendarDates = array_values(array_unique(array_map(
        static fn ($event) => $event['start']->format('Y-m-d'),
        array_filter($events, $matchesFilters)
    )));
    $events = array_values(array_filter($months[$month], $matchesFilters));
    $navigation = [
        ['month' => $keys[$position - 1] ?? null, 'arrow' => '←'],
        ['month' => $keys[$position + 1] ?? null, 'arrow' => '→'],
    ];
}

$days = [];
foreach ($events as $index => $event) {
    $days[$preview || $arrangementMode ? $index : $event['start']->format('Y-m-d')][] = $event;
}
?>
<section class="programm<?= $preview ? ' programm--preview' : '' ?><?= $arrangementMode ? ' programm--arrangement' : '' ?>"<?php if ($arrangementMode): ?> id="arrangement-dates" aria-label="<?= esc(t('stm.programme.dates', 'Termine')) ?>"<?php else: ?> aria-labelledby="programm-heading"<?php endif ?>>
  <?php if ($arrangementMode): ?>
    <h2 class="sr-only"><?= esc(t('stm.programme.dates', 'Termine')) ?></h2>
  <?php elseif ($preview): ?>
    <h2 class="programm__heading" id="programm-heading"><?= esc($previewHeading ?? t('stm.programme.upcoming', 'Kommende Aufführungen')) ?></h2>
  <?php else: ?>
    <h1 class="programm__heading" id="programm-heading"><?= $programmePage->title()->html() ?></h1>
    <?php snippet('programm-month', compact('navigation', 'month', 'monthLabel', 'programmeUrl', 'filters', 'filterStage')) ?>
    <form class="programm__filters" action="<?= esc($programmeUrl, 'attr') ?>" method="get" aria-label="<?= esc(t('stm.programme.filter.label', 'Spielplan filtern')) ?>" data-programme-filters>
      <input type="hidden" name="monat" value="<?= esc($month, 'attr') ?>">
      <input type="hidden" name="filterstufe" value="<?= $filterStage ?>">
      <button class="programm__filter" type="button" data-calendar-open aria-haspopup="dialog" aria-controls="programme-calendar" disabled><?= esc(t('stm.programme.date', 'Datum')) ?></button>
      <?php foreach ($filterOptions as $value => [$label, $level]): ?>
        <label class="programm__filter" data-filter-level="<?= $level ?>">
          <input type="checkbox" name="filter[]" value="<?= esc($value, 'attr') ?>"<?= in_array($value, $filters, true) ? ' checked' : '' ?>>
          <span><?= esc($label) ?></span>
        </label>
      <?php endforeach ?>
      <button class="programm__filter programm__filter--icon" type="button" data-filter-more aria-label="<?= esc(t('stm.programme.filter.more', 'Weitere Filter anzeigen')) ?>">
        <?php for ($i = 0; $i < 3; $i++): ?>
          <img src="<?= esc(url('assets/images/filter_dot_for_more_button.svg'), 'attr') ?>" width="6" height="6" alt="">
        <?php endfor ?>
      </button>
      <button class="programm__filter programm__filter--icon" type="button" data-filter-close aria-label="<?= esc(t('stm.programme.filter.close', 'Filtermenü zuklappen')) ?>">
        <?= svg('assets/images/filter_close_button.svg') ?>
      </button>
      <button class="programm__filter programm__filter--apply" type="submit"><?= esc(t('stm.programme.filter.apply', 'Filter anwenden')) ?></button>
    </form>
    <dialog class="programme-calendar" id="programme-calendar" aria-label="<?= esc(t('stm.programme.calendar.pickDate', 'Datum auswählen')) ?>" data-calendar-today="<?= $today ?>">
      <div class="programme-calendar__header">
        <button type="button" data-calendar-previous aria-label="<?= esc(t('stm.programme.calendar.previousMonth', 'Vorheriger Monat')) ?>"><img src="<?= esc(url('assets/images/calendar_arrow_left.svg'), 'attr') ?>" width="23" height="20" alt=""></button>
        <span data-calendar-month aria-live="polite"></span>
        <button type="button" data-calendar-next aria-label="<?= esc(t('stm.programme.calendar.nextMonth', 'Nächster Monat')) ?>"><img src="<?= esc(url('assets/images/calendar_arrow_right.svg'), 'attr') ?>" width="24" height="20" alt=""></button>
      </div>
      <div class="programme-calendar__weekdays" aria-hidden="true">
        <?php foreach ($weekdays as $weekday): ?><span><?= $weekday ?></span><?php endforeach ?>
      </div>
      <div class="programme-calendar__days" data-calendar-days tabindex="-1"></div>
    </dialog>
    <p class="programm__empty" data-programme-status role="status" hidden></p>
    <div data-programme-results data-calendar-dates="<?= esc(json_encode($calendarDates, JSON_THROW_ON_ERROR), 'attr') ?>">
  <?php endif ?>

  <?php if (!$available || !$events): ?>
    <p class="programm__empty"><?= esc(!$available ? t('stm.programme.unavailable', 'Der Spielplan ist derzeit nicht verfügbar.') : (!$preview && !$arrangementMode && $filters ? t('stm.programme.noMatchingPerformances', 'Keine Aufführungen für diese Filter gefunden.') : t('stm.programme.noPerformances', 'Keine Aufführungen geplant.'))) ?></p>
  <?php else: ?>
    <ul class="programm__days" role="list">
      <?php foreach ($days as $performances): ?>
        <?php $day = $performances[0]['start'] ?>
        <li class="programm__day"<?= !$preview && !$arrangementMode ? ' id="programm-date-' . $day->format('Y-m-d') . '" tabindex="-1"' : '' ?>>
          <time class="programm__date" datetime="<?= $day->format('Y-m-d') ?>">
            <span><?= esc($day->format('Y-m-d') === $today ? t('stm.date.today', 'Heute') : $weekdays[(int)$day->format('N') - 1]) ?></span>
            <span class="programm__date-number"><?= $day->format('j') ?><span class="programm__date-month"><?= $day->format('.n.') ?></span></span>
          </time>
          <ul class="programm__performances" role="list">
            <?php foreach ($performances as $event): ?>
              <?php
              $tags = [];
              $statusLabels = [
                  'premiere' => t('stm.programme.status.premiere', 'Premiere'),
                  'wiederaufnahme' => t('stm.programme.status.revival', 'Wiederaufnahme'),
                  'zum-letzten-mal-in-dieser-spielzeit' => t('stm.programme.status.lastOfSeason', 'Zum letzten Mal in dieser Spielzeit'),
                  'zum-letzten-mal' => t('stm.programme.status.last', 'Zum letzten Mal'),
                  'faellt-aus' => t('stm.programme.status.cancelled', 'Fällt aus'),
                  'abgesagt' => t('stm.programme.status.calledOff', 'Abgesagt'),
                  'festival' => t('stm.programme.status.festival', 'Festival'),
              ];
              foreach ($event['event_status'] as $status) {
                  if (isset($statusLabels[$status])) {
                      $tags[$status] = $statusLabels[$status];
                  }
              }
              $icons = [];
              if (in_array('fv', $event['event_merkmale'], true)) {
                  $icons[] = ['FV', t('stm.programme.generalSale', 'Freier Verkauf'), 'var/freier-verkauf.svg'];
              }
              $languages = array_intersect_key([
                  'englische-uebertitel' => t('stm.programme.surtitles.english', 'Mit englischen Übertiteln'),
                  'englisch-deutsche-uebertitel' => t('stm.programme.surtitles.german', 'In englischer Sprache mit deutschen Übertiteln'),
                  'gebaerdensprache' => t('stm.programme.surtitles.signLanguage', 'Übersetzung in Gebärdensprache'),
              ], array_flip($event['event_merkmale']));
              if ($languages) {
                  $icons[] = [t('stm.programme.surtitles.label', 'Sprache und Übertitel'), implode('; ', $languages), 'var/sprache.svg'];
              }
              foreach (['nachgespraech' => t('stm.programme.postShowDiscussion', 'Nachgespräch im Anschluss'), 'audiodeskription' => t('stm.programme.audioDescription', 'Mit Audiodeskription')] as $value => $label) {
                  if (in_array($value, $event['event_merkmale'], true)) {
                      $icons[] = [$label, $label, null];
                  }
              }
              foreach ($event['terminreihen'] as $series) {
                  $icons[] = [$series, strtr(t('stm.programme.series', 'Terminreihe {series}'), ['{series}' => $series]), null];
              }
              foreach ($event['preisgruppen'] as $priceGroup) {
                  $icons[] = [$priceGroup, $priceGroup, null];
              }
              foreach ($event['abonnements'] as $subscription) {
                  $filename = strtolower(strtr($subscription, ['Ä' => 'ae', 'Ö' => 'oe', 'Ü' => 'ue', 'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue']));
                  $filename = str_replace(' ', '-', $filename);
                  $path = preg_match('/^abo-[a-z0-9-]+$/D', $filename) ? 'abonnement/' . $filename . '.svg' : null;
                  if ($path && !is_file(kirby()->root('index') . '/assets/images/programme_icons/' . $path)) {
                      $path = null;
                  }
                  $icons[] = [$subscription, $subscription, $path];
              }
              if ($event['einfuehrung'] !== '') {
                  $icons[] = [t('stm.programme.introduction', 'Einführung'), strtr(t('stm.programme.introductionAt', 'Einführung um {time} Uhr'), ['{time}' => $event['einfuehrung']]), 'var/einfuehrung.svg'];
              }
              if (ctype_digit($event['altersempfehlung']) && (int)$event['altersempfehlung'] >= 2 && (int)$event['altersempfehlung'] <= 18) {
                  $age = (int)$event['altersempfehlung'];
                  $icons[] = [$age . ' +', strtr(t('stm.programme.ageRecommendation', 'Altersempfehlung ab {age} Jahren'), ['{age}' => $age]), 'age/' . $age . 'plus.svg'];
              }
              foreach ([
                  'urauffuehrung' => [t('stm.programme.worldPremiereShort', 'UA'), t('stm.programme.worldPremiere', 'Uraufführung')],
                  'deutsche-erstauffuehrung' => [t('stm.programme.germanPremiereShort', 'DE'), t('stm.programme.germanPremiere', 'Deutsche Erstaufführung')],
                  'deutschsprachige-erstauffuehrung' => [t('stm.programme.germanLanguagePremiereShort', 'DSE'), t('stm.programme.germanLanguagePremiere', 'Deutschsprachige Erstaufführung')],
              ] as $value => [$short, $label]) {
                  if (in_array($value, $event['produktionsmerkmale'], true)) {
                      $icons[] = [$short, $label, 'var/' . $value . '.svg'];
                  }
              }
              if (trim($event['zusatzhinweis']) !== '') {
                  $icons[] = [t('stm.notice.label', 'Hinweis'), $event['zusatzhinweis'], 'var/Icons.svg'];
              }
              ?>
              <li class="programm__event"<?= !$preview && !$arrangementMode ? ' id="' . esc($event['anchor'], 'attr') . '"' : '' ?>>
                <div class="programm__title">
                  <h3>
                    <?php if ($event['url'] && !$arrangementMode): ?>
                      <a href="<?= esc($event['url'], 'attr') ?>"><?= esc($event['title']) ?></a>
                    <?php else: ?>
                      <?= esc($event['title']) ?>
                    <?php endif ?>
                  </h3>
                  <?php if ($icons): ?>
                    <div class="programm__icons">
                      <?php foreach ($icons as $iconIndex => [$short, $label, $path]): ?>
                        <?php $tooltipId = ($preview ? 'preview-' : '') . $event['anchor'] . '-info-' . $iconIndex ?>
                        <button class="programm__icon<?= $path ? '' : ' programm__icon--text' ?>" type="button" aria-label="<?= esc($short, 'attr') ?>" aria-describedby="<?= esc($tooltipId, 'attr') ?>">
                          <?php if ($path): ?>
                            <img src="<?= esc(url('assets/images/programme_icons/' . $path), 'attr') ?>" alt="">
                          <?php else: ?>
                            <?= esc($short) ?>
                          <?php endif ?>
                          <span class="programm__tooltip" id="<?= esc($tooltipId, 'attr') ?>" role="tooltip"><?= esc($label) ?></span>
                        </button>
                      <?php endforeach ?>
                    </div>
                  <?php endif ?>
                </div>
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
                      <?php $ticketLabel = $lowTickets ? t('stm.programme.lastTickets', 'Letzte Tickets') : t('stm.programme.tickets', 'Tickets') ?>
                      <a<?= $lowTickets ? ' class="programm__ticket--low"' : '' ?> href="<?= esc($event['ticket'], 'attr') ?>" aria-label="<?= esc(strtr(t('stm.programme.ticketLabel', '{label}: {title} am {date}'), ['{label}' => $ticketLabel, '{title}' => $event['title'], '{date}' => $event['start']->format('d.m.Y, H:i')])) ?>"><?= esc($ticketLabel) ?></a>
                    <?php endif ?>
                    <?php if ($event['status'] !== '' && !$lowTickets): ?>
                      <span class="programm__status<?= $event['status'] === 'Ausverkauft' ? ' programm__status--sold-out' : '' ?>"><?= esc(match ($event['status']) {
                        'Ausverkauft' => t('stm.programme.soldOut', 'Ausverkauft'),
                        'Letzte Tickets' => t('stm.programme.lastTickets', 'Letzte Tickets'),
                        default => $event['status'],
                      }) ?></span>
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

  <?php if ($preview && ($previewMore ?? true)): ?>
    <div class="programm__more"><a class="button button--primary" href="<?= esc($programmeUrl, 'attr') ?>"><?= esc(t('stm.programme.open', 'Zum Spielplan')) ?></a></div>
  <?php elseif (!$preview && !$arrangementMode && $events && count($keys) > 1): ?>
    <?php snippet('programm-month', compact('navigation', 'month', 'monthLabel', 'programmeUrl', 'filters', 'filterStage')) ?>
  <?php endif ?>
  <?php if (!$preview && !$arrangementMode): ?>
    </div>
  <?php endif ?>
</section>
