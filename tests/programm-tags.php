<?php

require dirname(__DIR__, 4) . '/kirby/bootstrap.php';

use Kirby\Cms\App;
use Kirby\Filesystem\Dir;
use Kirby\Filesystem\F;

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = sys_get_temp_dir() . '/stm-programm-tags-' . bin2hex(random_bytes(8));
$plugin = dirname(__DIR__);
$first = new DateTimeImmutable('first day of next month', new DateTimeZone('Europe/Berlin'));
$second = $first->modify('+1 day');

try {
    F::write($root . '/content/site.txt', "Title: Test\n");
    F::write($root . '/content/programm/programm.txt', "Title: Spielplan\n\n----\n\nUuid: stm2026spielplan\n");
    F::write($root . '/site/snippets/layout.php', '<?= $slot ?>');
    F::write($root . '/assets/images/programme_icons/abonnement/abo-a1.svg', '<svg/>');
    F::write($root . '/assets/images/programme_icons/abonnement/abo-ue.svg', '<svg/>');
    F::write($root . '/content/programm/arrangement/stmcalendar_arrangement.txt', "Title: Arrangement\n\n----\n\nEventimid: 123\n\n----\n\nEventimproduktion: 42\n\n----\n\nAltersempfehlung: 13\n\n----\n\nProduktionsmerkmale: urauffuehrung, deutsche-erstauffuehrung\n");
    F::write($root . '/content/programm/empty/stmcalendar_arrangement.txt', "Title: Empty\n");
    F::write(
        $root . '/content/programm/arrangement/123-' . $first->format('Ymd') . '/stmcalendar_arrangement_event.txt',
        "Event-status: premiere, zum-letzten-mal-in-dieser-spielzeit\n\n----\n\nEvent-merkmale: fv, englische-uebertitel, audiodeskription\n\n----\n\nTerminreihen: T1\n\n----\n\nPreisgruppen: PrGr III\n\n----\n\nAbonnements: Abo A1, Abo Ü, Abo Neu\n\n----\n\nEinfuehrung: 18:30:00\n\n----\n\nZusatzhinweis: Hinweis <Test>\n"
    );
    F::write(
        $root . '/content/programm/arrangement/124-' . $second->format('Ymd') . '/stmcalendar_arrangement_event.txt',
        "Event-status: wiederaufnahme\n"
    );
    foreach (['126' => 'zum-letzten-mal', '127' => 'abgesagt', '128' => 'festival', '130' => 'faellt-aus'] as $id => $status) {
        F::write(
            $root . '/content/programm/arrangement/' . $id . '-' . $second->format('Ymd') . '/stmcalendar_arrangement_event.txt',
            "Event-status: $status\n"
        );
    }

    require $plugin . '/index.php';
    $app = new App(['roots' => ['index' => $root], 'options' => ['cache.pages' => false]]);
    $event = static fn (string $id, string $production, DateTimeImmutable $date, string $title, string $status = '2', string $genre = '', string $venue = '') =>
        '<veranstaltung id="' . $id . '"><produktion>' . $production . '</produktion><datum>'
        . $date->format('d.m.Y') . '</datum><veranstaltungsbeginn>1930</veranstaltungsbeginn><titel>'
        . $title . '</titel><status>' . $status . '</status><kunstgattung>' . $genre . '</kunstgattung><spielort>'
        . $venue . '</spielort></veranstaltung>';
    $app->cache('stm.stm-api')->set('eventim-xml', '<eventiminhouseweb>'
        . $event('123', '42', $first, 'First', '2', '10', 'Großes Haus')
        . $event('123', '42', $second, 'Second')
        . $event('124', '42', $second, 'Production', '0')
        . $event('125', '43', $second, 'Unlinked', '2', '', 'Zum grünen Kakadu')
        . $event('126', '42', $second, 'Last', '2', '4', 'U 17')
        . $event('127', '42', $second, 'Cancelled', '2', '1', 'Großes Haus')
        . $event('128', '42', $second, 'Festival', '1', '22', 'U 17')
        . $event('130', '42', $second, 'Falls out')
        . '<veranstaltung id="131"><produktion>42</produktion><datum>' . $second->format('d.m.Y') . '</datum><titel>No time</titel></veranstaltung>'
        . $event('129', '43', $first->modify('+1 month'), 'Later')
        . '</eventiminhouseweb>', 5);

    $programmePage = $app->page('programm');
    $eventBlueprint = $programmePage->children()->find('arrangement')->children()->find('123-' . $first->format('Ymd'))->blueprint();
    check($eventBlueprint->field('event_status')['type'] === 'multiselect', 'Event statuses cannot be combined');
    check($eventBlueprint->field('premiere') === null, 'Separate premiere toggle still exists');
    $events = array_column($programmePage->programme()['events'], null, 'title');
    check($events['First']['event_status'] === ['premiere', 'zum-letzten-mal-in-dieser-spielzeit'], 'Combined statuses were not preserved');
    check($events['Second']['event_status'] === [], 'Editorial tags leaked to another date');
    check($events['Production']['event_status'] === ['wiederaufnahme'] && $events['Production']['url'] !== null, 'Production-linked event lost its status or arrangement link');
    check($events['Unlinked']['event_status'] === [] && $events['Unlinked']['url'] === null, 'Unlinked event received editorial metadata');
    check($events['First']['abonnements'] === ['Abo A1', 'Abo Ü', 'Abo Neu'] && $events['Second']['abonnements'] === [], 'Subscriptions leaked between dates');
    check($events['First']['altersempfehlung'] === '13' && $events['Second']['altersempfehlung'] === '13' && $events['Unlinked']['altersempfehlung'] === '', 'Production metadata did not follow arrangement links');
    foreach (['Last' => 'zum-letzten-mal', 'Cancelled' => 'abgesagt', 'Festival' => 'festival', 'Falls out' => 'faellt-aus'] as $title => $status) {
        check($events[$title]['event_status'] === [$status], "$title lost its editorial status");
    }

    $_GET['monat'] = $first->format('Y-m');
    $html = snippet('programm', ['programmePage' => $programmePage], true);
    check($events['First']['anchor'] !== $events['Second']['anchor'], 'Performances on different dates share an anchor');
    check(str_contains($html, 'id="' . $events['First']['anchor'] . '"') && str_contains($html, 'id="' . $events['Second']['anchor'] . '"'), 'Programme event anchors are missing');
    preg_match('/data-calendar-dates="([^"]+)"/', $html, $calendarData);
    $calendarDates = json_decode(html_entity_decode($calendarData[1] ?? '', ENT_QUOTES), true, 512, JSON_THROW_ON_ERROR);
    check($calendarDates === [$first->format('Y-m-d'), $second->format('Y-m-d'), $first->modify('+1 month')->format('Y-m-d')], 'Calendar dates did not include unique matching dates across months');
    check(str_contains($html, 'id="programm-date-' . $second->format('Y-m-d') . '"'), 'Calendar jump target is missing');
    check(substr_count($html, 'data-programme-results') === 1, 'Full programme is missing its results region');
    check(str_contains($html, 'data-programme-status role="status" hidden'), 'Programme update status is missing');
    check(substr_count($html, 'programm__tag--premiere') === 1, 'Premiere tag was not rendered exactly once');
    check(substr_count($html, 'programm__tag--zum-letzten-mal"') === 1, 'Last-performance tag was not rendered exactly once');
    check(substr_count($html, 'programm__tag--wiederaufnahme') === 1, 'Revival tag was not rendered exactly once');
    check(substr_count($html, 'programm__tag--abgesagt') === 1 && str_contains($html, '>Abgesagt</span>'), 'Cancelled tag was not rendered');
    check(substr_count($html, 'programm__tag--festival') === 1 && str_contains($html, '>Festival</span>'), 'Festival tag was not rendered');
    check(str_contains($html, '>Zum letzten Mal in dieser Spielzeit</span>') && str_contains($html, '>Fällt aus</span>'), 'New status tags were not rendered');
    foreach (['var/freier-verkauf.svg', 'var/sprache.svg', 'var/einfuehrung.svg', 'var/urauffuehrung.svg', 'var/deutsche-erstauffuehrung.svg', 'abonnement/abo-a1.svg', 'abonnement/abo-ue.svg', 'age/13plus.svg', 'var/Icons.svg'] as $icon) {
        check(str_contains(html_entity_decode($html, ENT_QUOTES), 'programme_icons/' . $icon), 'Icon missing: ' . $icon);
    }
    foreach (['Einführung um 18:30 Uhr', 'Mit englischen Übertiteln', 'Altersempfehlung ab 13 Jahren', 'Terminreihe T1', 'PrGr III', 'Abo Neu', 'Hinweis &lt;Test&gt;'] as $label) {
        check(str_contains($html, $label), 'Tooltip or fallback badge missing: ' . $label);
    }
    check(!str_contains(html_entity_decode($html, ENT_QUOTES), 'abonnement/abo-neu.svg') && str_contains($html, 'programm__icon--text'), 'Unknown subscription did not fall back to text');
    check(str_contains($html, 'aria-describedby=') && str_contains($html, 'role="tooltip"'), 'Icon tooltips are not accessible');
    check(str_contains($html, 'Tickets</a>'), 'Editorial tags displaced the ticket link');
    check(str_contains($html, 'Ausverkauft'), 'Editorial tags displaced the sold-out status');
    $preview = snippet('programm', ['programmePage' => $programmePage, 'preview' => true], true);
    check(str_contains($preview, 'programm__tag--premiere') && str_contains($preview, 'programm__tag--wiederaufnahme'), 'Preview lost editorial tags');
    check(str_contains(html_entity_decode($preview, ENT_QUOTES), 'programme_icons/abonnement/abo-a1.svg'), 'Preview lost programme icons');
    check(!str_contains($preview, 'data-programme-results'), 'Filter results region appeared in the homepage preview');
    check(!str_contains($preview, 'id="event-'), 'Preview contains programme event anchors');
    $arrangementHtml = snippet('programm', [
        'programmePage' => $programmePage,
        'arrangement' => $programmePage->children()->find('arrangement'),
    ], true);
    check(str_contains($arrangementHtml, 'id="arrangement-dates"')
        && preg_match('/<h3>\s*First\s*<\/h3>/', $arrangementHtml)
        && preg_match('/<h3>\s*Production\s*<\/h3>/', $arrangementHtml)
        && !preg_match('/<h3>\s*Unlinked\s*<\/h3>/', $arrangementHtml)
        && !str_contains($arrangementHtml, 'data-programme-filters')
        && str_contains($arrangementHtml, 'programm__tag--premiere')
        && str_contains($arrangementHtml, 'Ausverkauft'),
        'Arrangement dates lost linked performances, status or ticket information');
    $emptyArrangementHtml = snippet('programm', [
        'programmePage' => $programmePage,
        'arrangement' => $programmePage->children()->find('empty'),
    ], true);
    check(str_contains($emptyArrangementHtml, 'Keine Aufführungen geplant.'),
        'Arrangement without performances lost its empty state');

    $renderFiltered = static function (array $filters) use ($app, $programmePage, $first): string {
        $_GET = ['monat' => $first->format('Y-m'), 'filter' => $filters, 'filterstufe' => '2'];
        $app->clone();
        return snippet('programm', ['programmePage' => $programmePage], true);
    };
    $filtered = $renderFiltered(['premieren', 'schauspiel', 'tanz', 'grosses-haus']);
    check(str_contains($filtered, '>First</a>') && !str_contains($filtered, '>Last</a>'), 'Filters did not combine genres with venue and premiere');
    preg_match('/data-calendar-dates="([^"]+)"/', $filtered, $filteredCalendarData);
    check(json_decode(html_entity_decode($filteredCalendarData[1] ?? '', ENT_QUOTES), true, 512, JSON_THROW_ON_ERROR) === [$first->format('Y-m-d')], 'Calendar did not respect active filters across months');
    preg_match('/<nav class="programm__months".*?<\/nav>/s', $filtered, $navigationHtml);
    preg_match('/href="([^"]+)"/', $navigationHtml[0] ?? '', $monthLink);
    parse_str(parse_url(html_entity_decode($monthLink[1] ?? ''), PHP_URL_QUERY) ?? '', $query);
    check(($query['filter'] ?? []) === ['premieren', 'schauspiel', 'tanz', 'grosses-haus'] && ($query['filterstufe'] ?? '') === '2', 'Month navigation lost selected filters or expansion state');
    $filtered = $renderFiltered(['tanz', 'konzert', 'u17']);
    check(str_contains($filtered, '>Last</a>') && str_contains($filtered, '>Festival</a>') && !str_contains($filtered, '>Cancelled</a>'), 'Multiple genres or normalized venue did not match');
    $filtered = $renderFiltered(['oper']);
    check(str_contains($filtered, '>Cancelled</a>') && !str_contains($filtered, '>Last</a>'), 'Oper did not match the Musiktheater category');
    $filtered = $renderFiltered(['restkarten']);
    check(str_contains($filtered, '>Festival</a>') && !str_contains($filtered, '>Production</a>'), 'Last-ticket filter included the wrong events');
    $filtered = $renderFiltered(['kakadu-bar']);
    check((bool)preg_match('/>\\s*Unlinked\\s*<\\/h3>/', $filtered) && !str_contains($filtered, '>Festival</a>'), 'Kakadu venue filter did not match the Eventim venue');
    $filtered = $renderFiltered(['premieren', 'u17']);
    check(str_contains($filtered, 'Keine Aufführungen für diese Filter gefunden.'), 'Filtered empty state is missing');
    check(!str_contains(snippet('programm', ['programmePage' => $programmePage, 'preview' => true], true), 'data-programme-filters'), 'Filters appeared in the homepage preview');

    $app = $app->clone();
    $programmePage = $app->page('programm');
    $eventPage = $programmePage->children()->find('arrangement')->children()->find('123-' . $second->format('Ymd'));
    $eventPage->render();
    check($app->response()->code() === 302, 'Event frontend did not redirect');
    $location = $app->response()->headers()['Location'] ?? '';
    check(str_ends_with($location, '?monat=' . $second->format('Y-m') . '#' . $events['Second']['anchor']), 'Event redirect did not select the correct month and performance');

    $app = $app->clone();
    $missing = $app->page('programm')->children()->find('arrangement')->children()->find('131-' . $second->format('Ymd'));
    $missingHtml = $missing->render();
    check($app->response()->code() === 404 && str_contains($missingHtml, 'nicht im Spielplan verfügbar'), 'Unlisted performance did not report that it is unavailable');

    echo "PASS: programme editorial tags, per-date isolation, production links and tickets.\n";
} finally {
    if (is_dir($root)) {
        Dir::remove($root);
    }
}
