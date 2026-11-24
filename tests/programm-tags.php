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
    F::write($root . '/content/programm/programm.txt', "Title: Spielplan\n");
    F::write($root . '/content/programm/arrangement/stmcalendar_arrangement.txt', "Title: Arrangement\n\n----\n\nEventimid: 123\n\n----\n\nEventimproduktion: 42\n");
    F::write(
        $root . '/content/programm/arrangement/123-' . $first->format('Ymd') . '/stmcalendar_arrangement_event.txt',
        "Event-status: premiere\n"
    );
    F::write(
        $root . '/content/programm/arrangement/124-' . $second->format('Ymd') . '/stmcalendar_arrangement_event.txt',
        "Event-status: wiederaufnahme\n"
    );
    foreach (['126' => 'zum-letzten-mal', '127' => 'abgesagt', '128' => 'festival'] as $id => $status) {
        F::write(
            $root . '/content/programm/arrangement/' . $id . '-' . $second->format('Ymd') . '/stmcalendar_arrangement_event.txt',
            "Event-status: $status\n"
        );
    }

    require $plugin . '/index.php';
    $app = new App(['roots' => ['index' => $root], 'options' => ['cache.pages' => false]]);
    $event = static fn (string $id, string $production, DateTimeImmutable $date, string $title, string $status = '2') =>
        '<veranstaltung id="' . $id . '"><produktion>' . $production . '</produktion><datum>'
        . $date->format('d.m.Y') . '</datum><veranstaltungsbeginn>1930</veranstaltungsbeginn><titel>'
        . $title . '</titel><status>' . $status . '</status></veranstaltung>';
    $app->cache('stm.stm-api')->set('eventim-xml', '<eventiminhouseweb>'
        . $event('123', '42', $first, 'First')
        . $event('123', '42', $second, 'Second')
        . $event('124', '42', $second, 'Production', '0')
        . $event('125', '43', $second, 'Unlinked')
        . $event('126', '42', $second, 'Last')
        . $event('127', '42', $second, 'Cancelled')
        . $event('128', '42', $second, 'Festival')
        . '</eventiminhouseweb>', 5);

    $programmePage = $app->page('programm');
    $eventBlueprint = $programmePage->children()->find('arrangement')->children()->find('123-' . $first->format('Ymd'))->blueprint();
    check(array_keys($eventBlueprint->field('event_status')['options']) === ['premiere', 'wiederaufnahme', 'zum-letzten-mal', 'abgesagt', 'festival'], 'Panel status options do not match the supported tags');
    check($eventBlueprint->field('premiere') === null, 'Separate premiere toggle still exists');
    $events = array_column($programmePage->programme()['events'], null, 'title');
    check($events['First']['event_status'] === 'premiere', 'First date lost its premiere status');
    check($events['Second']['event_status'] === '', 'Editorial tags leaked to another date');
    check($events['Production']['event_status'] === 'wiederaufnahme' && $events['Production']['url'] !== null, 'Production-linked event lost its status or arrangement link');
    check($events['Unlinked']['event_status'] === '' && $events['Unlinked']['url'] === null, 'Unlinked event received editorial metadata');
    foreach (['Last' => 'zum-letzten-mal', 'Cancelled' => 'abgesagt', 'Festival' => 'festival'] as $title => $status) {
        check($events[$title]['event_status'] === $status, "$title lost its editorial status");
    }

    $_GET['monat'] = $first->format('Y-m');
    $html = snippet('programm', ['programmePage' => $programmePage], true);
    check(substr_count($html, 'programm__tag--premiere') === 1, 'Premiere tag was not rendered exactly once');
    check(substr_count($html, 'programm__tag--zum-letzten-mal') === 1, 'Last-performance tag was not rendered exactly once');
    check(substr_count($html, 'programm__tag--wiederaufnahme') === 1, 'Revival tag was not rendered exactly once');
    check(substr_count($html, 'programm__tag--abgesagt') === 1 && str_contains($html, '>Abgesagt</span>'), 'Cancelled tag was not rendered');
    check(substr_count($html, 'programm__tag--festival') === 1 && str_contains($html, '>Festival</span>'), 'Festival tag was not rendered');
    check(str_contains($html, 'Tickets</a>'), 'Editorial tags displaced the ticket link');
    check(str_contains($html, 'Ausverkauft'), 'Editorial tags displaced the sold-out status');
    $preview = snippet('programm', ['programmePage' => $programmePage, 'preview' => true], true);
    check(str_contains($preview, 'programm__tag--premiere') && str_contains($preview, 'programm__tag--wiederaufnahme'), 'Preview lost editorial tags');

    echo "PASS: programme editorial tags, per-date isolation, production links and tickets.\n";
} finally {
    if (is_dir($root)) {
        Dir::remove($root);
    }
}
