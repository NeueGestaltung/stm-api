<?php

load([
  'Stm\\Api\\ArrangementPanel' => __DIR__ . '/src/ArrangementPanel.php',
  'Stm\\Api\\MixedStorage' => __DIR__ . '/src/MixedStorage.php',
  'StmcalendarArrangementPage' => __DIR__ . '/models/StmcalendarArrangementPage.php',
  'StmcalendarArrangementEventPage' => __DIR__ . '/models/StmcalendarArrangementEventPage.php',
  'ProgrammPage' => __DIR__ . '/models/ProgrammPage.php',
]);

Kirby::plugin('stm/stm-api', [
  'options' => [
    'cache' => true,
  ],
  'collections' => [
    'arrangements' => function ($kirby) {
      return $kirby->site()->index()->filterBy('intendedTemplate', 'stmcalendar_arrangement');
    },
  ],
  'pageModels' => [
    'stmcalendar_arrangement' => 'StmcalendarArrangementPage',
    'stmcalendar_arrangement_event' => 'StmcalendarArrangementEventPage',
    'programm' => 'ProgrammPage',
  ],
  'blueprints' => [
    'pages/stmcalendar' => __DIR__ . '/blueprints/pages/stmcalendar.yml',
    'pages/stmcalendar_arrangement' => __DIR__ . '/blueprints/pages/stmcalendar_arrangement.yml',
    'pages/stmcalendar_arrangement_event' => __DIR__ . '/blueprints/pages/stmcalendar_arrangement_event.yml',
    'pages/programm' => __DIR__ . '/blueprints/pages/programm.yml',
    'blocks/stmcalendar' => __DIR__ . '/blueprints/blocks/stmcalendar.yml',
  ],
  'snippets' => [
    'blocks/stmcalendar' => __DIR__ . '/snippets/blocks/stmcalendar.php',
    'programm' => __DIR__ . '/snippets/programm.php',
    'programm-month' => __DIR__ . '/snippets/programm-month.php',
  ],
  'templates' => [
    'stmcalendar_arrangement' => __DIR__ . '/templates/pages/stmcalendar_arrangement.php',
    'stmcalendar_arrangement_event' => __DIR__ . '/templates/pages/stmcalendar_arrangement_event.php',
    'stmcalendar'             => __DIR__ . '/templates/pages/stmcalendar.php',
    'programm'                => __DIR__ . '/templates/pages/programm.php',
  ],
  'routes' => [
    [
      'pattern' => 'stm/eventim-export',
      'method'  => 'GET',
      'action'  => function () {
        $cache = kirby()->cache('stm.stm-api');
        $xml   = $cache->get('eventim-xml');

        if ($xml === null) {
          $remote = \Kirby\Http\Remote::get(
            'https://ticket.staatstheater-mainz.de/eventim.webshop/export/export',
            ['timeout' => 10]
          );

          if ($remote->code() !== 200) {
            return \Kirby\Http\Response::json(['error' => 'Upstream error'], 502);
          }

          $xml = $remote->content();
          $cache->set('eventim-xml', $xml, 5);
        }

        return new \Kirby\Http\Response($xml, 'application/xml', 200);
      },
    ],
    [
      'pattern' => 'stm/page-for-event/(:any)',
      'method'  => 'GET',
      'action'  => function (string $id) {
        $pages = kirby()->collection('arrangements');
        foreach ($pages as $page) {
          if (
            in_array($id, $page->eventimid()->split(), true) ||
            $page->children()->findBy('eventimid', $id) !== null
          ) {
            return \Kirby\Http\Response::json([
              'url'   => $page->panel()->url(),
              'title' => $page->title()->value(),
            ], 200);
          }
        }
        return \Kirby\Http\Response::json(null, 200);
      },
    ],
    [
      'pattern' => 'stm/event-page/(:any)/(:any)',
      'method'  => 'GET',
      'action'  => function (string $id, string $date) {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) !== 1) {
          return \Kirby\Http\Response::json(['error' => 'Invalid date'], 400);
        }

        $arrangementFound = false;
        foreach (kirby()->collection('arrangements') as $arrangement) {
          if (in_array($id, $arrangement->eventimid()->split(), true)) {
            $arrangementFound = true;
          }
          foreach ($arrangement->children() as $event) {
            if ((string)$event->eventimid()->value() !== $id) {
              continue;
            }
            $arrangementFound = true;
            if ((string)$event->date()->value() === $date) {
              return \Kirby\Http\Response::json([
                'url' => $event->panel()->url(),
              ], 200);
            }
          }
        }

        return \Kirby\Http\Response::json([
          'error' => 'Event page not found',
          'code' => $arrangementFound ? 'event_not_found' : 'arrangement_required',
        ], 404);
      },
    ],
    [
      'pattern' => 'stm/eventim-productions',
      'method'  => 'GET',
      'action'  => function () {
        $response = kirby()->call('stm/eventim-export', 'GET');
        if ($response->code() !== 200) {
          error_log('Eventim production options: export unavailable.');
          return \Kirby\Http\Response::json(['error' => 'Eventim export unavailable'], 502);
        }

        $xml = @simplexml_load_string($response->body(), SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        if ($xml === false || $xml->getName() !== 'eventiminhouseweb') {
          error_log('Eventim production options: invalid export.');
          return \Kirby\Http\Response::json(['error' => 'Invalid Eventim export'], 502);
        }

        $productions = [];
        foreach ($xml->veranstaltung as $event) {
          $id = trim((string)$event->produktion);
          if (!ctype_digit($id) || (int)$id <= 0 || isset($productions[$id])) {
            continue;
          }
          $title = trim((string)$event->titel);
          $productions[$id] = [
            'value' => $id,
            'text' => $title !== '' ? "{$id} – {$title}" : $id,
          ];
        }

        return \Kirby\Http\Response::json(array_values($productions), 200);
      },
    ],
    [
      'pattern' => 'stm/eventim-ids',
      'method'  => 'GET',
      'action'  => function () {
        $cache = kirby()->cache('stm.stm-api');
        $xml   = $cache->get('eventim-xml');

        if ($xml === null) {
          $remote = \Kirby\Http\Remote::get(
            'https://ticket.staatstheater-mainz.de/eventim.webshop/export/export',
            ['timeout' => 10]
          );

          if ($remote->code() !== 200) {
            return \Kirby\Http\Response::json([], 200);
          }

          $xml = $remote->content();
          $cache->set('eventim-xml', $xml, 5);
        }

        $xmlObj = simplexml_load_string($xml);
        $result = [];

        foreach ($xmlObj->veranstaltung ?? [] as $v) {
          $id    = (string) ($v->attributes()['id'] ?? '');
          $titel = trim((string) ($v->titel ?? $id));

          if ($id === '') {
            continue;
          }

          $result[] = [
            'value' => $id,
            'text'  => $titel ? "{$id} – {$titel}" : $id,
          ];
        }

        // deduplicate by value
        $seen   = [];
        $unique = [];
        foreach ($result as $item) {
          if (!isset($seen[$item['value']])) {
            $seen[$item['value']] = true;
            $unique[]             = $item;
          }
        }

        return \Kirby\Http\Response::json($unique, 200);
      },
    ],
  ],
]);