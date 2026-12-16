<?php

require dirname(__DIR__, 4) . '/kirby/bootstrap.php';

use Kirby\Cms\App;
use Kirby\Cms\Language;
use Kirby\Content\VersionCache;
use Kirby\Content\VersionId;
use Kirby\Data\Data;
use Kirby\Filesystem\Dir;
use Kirby\Filesystem\F;

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = sys_get_temp_dir() . '/stm-mixed-content-' . bin2hex(random_bytes(8));
$plugin = dirname(__DIR__);

try {
    F::write($root . '/content/site.txt', "Title: Test\n");
    F::write($root . '/content/calendar/stmcalendar.txt', "Title: Calendar\n");
    F::write($root . '/content/calendar/arrangement/stmcalendar_arrangement.txt', "Title: Arrangement\n\n----\n\nEventimid: 123\n\n----\n\nEventimproduktion: 42\n\n----\n\nTheasoftid: 236\n");
    F::write($root . '/theaexport/productions.csv', "\xEF\xBB\xBF\"ProductionId\",\"InternalTitle\",\"ProductionInfo\",\"Title\",\"GenreId\",\"Writer\",\"Description\",\"DefaultPerformanceDuration\"\n\"236\",\"Internal title\",\"2026/27\",\"Anatevka\",\"17\",\"Jerry Bock/Joseph Stein\",\"Description <test>\",\"02:30\"\n\"251\",\"\",\"\",\"\"\"KUNST\"\"\",\"999\",\"A <writer>\",\"\",\"\"\n");
    F::write($root . '/theaexport/genres.csv', "\xEF\xBB\xBF\"GenreId\",\"Name\",\"BranchId\"\n\"17\",\"Komödie\",\"2\"\n");
    F::write($root . '/theaexport/branches.csv', "BranchId,Name\n2,Schauspiel\n");
    F::write($root . '/theaexport/activities.csv', <<<'CSV'
ActivityId,ProductionId,ParentActivityId,ActivityTypeId,StageId,Date,StartTime,EndTime,ActivityStatusId
301,236,,24,1,2026-11-25,19:30,22:00,10
302,,301,72,2,2026-11-25,19:00,19:20,10
303,251,,24,2,2026-11-24,20:00,22:00,10
304,236,,24,2,2026-11-23,19:30,22:00,-1
CSV);
    F::write($root . '/theaexport/activitytypes.csv', "ActivityTypeId,Name,IsPerformance,IsPremiere\n24,Premiere,1,1\n72,Einführung,0,0\n");
    F::write($root . '/theaexport/activityStatus.csv', "ActivityStatusId,Name,StatusType\n10,normal,normal\n-1,ausgefallen,canceled\n");
    F::write($root . '/theaexport/stages.csv', "StageId,Name\n1,Großes Haus\n2,U17\n");
    F::write($root . '/theaexport/roles.csv', "\xEF\xBB\xBF\"RoleId\",\"ProductionId\",\"Name\"\n\"10\",\"236\",\"Role <one>\"\n\"20\",\"251\",\"Other role\"\n");
    F::write($root . '/theaexport/persons.csv', "\xEF\xBB\xBF\"PersonId\",\"FirstName\",\"LastName\"\n\"1\",\"First\",\"Person\"\n\"2\",\"Second\",\"Person\"\n\"3\",\"Other\",\"Person\"\n");
    F::write($root . '/theaexport/basiccasts.csv', "\xEF\xBB\xBF\"RoleId\",\"PersonId1\",\"PersonId2\",\"PersonId3\",\"PersonId4\",\"SeasonId\"\n\"10\",\"1\",\"2\",\"\",\"\",\"1\"\n\"10\",\"1\",\"\",\"\",\"\",\"2\"\n\"20\",\"3\",\"\",\"\",\"\",\"\"\n");
    F::write($root . '/site/snippets/layout.php', '<?= $slot ?>');
    F::write($root . '/content/calendar/other/stmcalendar_arrangement.txt', "Title: Other\n\n----\n\nTheasoftid: 251\n");
    F::write($root . '/content/calendar/missing/stmcalendar_arrangement.txt', "Title: Missing\n\n----\n\nTheasoftid: 999\n");
    $localRoot = $root . '/content/calendar/arrangement/123-20261125';
    F::write($localRoot . '/stmcalendar_arrangement_event.txt', "Beschreibung: Local description\n\n----\n\nUuid: existing-event-uuid\n");
    F::write($localRoot . '/image.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
    $localRoot = realpath($localRoot);

    require $plugin . '/index.php';
    $app = new App([
        'roots' => ['index' => $root],
        'options' => ['cache.pages' => false],
    ]);

    $feed = static fn (string $time) => '<eventiminhouseweb>'
        . '<veranstaltung id="123"><produktion>42</produktion><datum>25.11.2026</datum><veranstaltungsbeginn>' . $time . '</veranstaltungsbeginn><titel>Imported title</titel></veranstaltung>'
        . '<veranstaltung id="123"><datum>26.11.2026</datum><veranstaltungsbeginn>2000</veranstaltungsbeginn><titel>Second event</titel></veranstaltung>'
        . '<veranstaltung id="124"><produktion>42</produktion><datum>27.11.2026</datum><veranstaltungsbeginn>2000</veranstaltungsbeginn><titel>Production-linked event</titel><spielstaette>Test venue</spielstaette><hinweis>Imported note</hinweis></veranstaltung>'
        . '<veranstaltung id="125"><produktion>43</produktion><datum>27.11.2026</datum><veranstaltungsbeginn>2000</veranstaltungsbeginn><titel>Unrelated production</titel></veranstaltung>'
        . '<veranstaltung><produktion>0</produktion><titel>Invalid production</titel></veranstaltung>'
        . '</eventiminhouseweb>';
    $app->cache('stm.stm-api')->set('eventim-xml', $feed('1930'), 5);
    $arrangement = $app->page('calendar/arrangement');
    check($arrangement->blueprint()->field('untertitel')['type'] === 'text', 'Subtitle field is missing from the Panel');
    check(!str_contains($arrangement->render(), 'arrangement__subtitle'), 'Empty subtitle was rendered');
    $withSubtitle = $arrangement->save(['untertitel' => 'Subtitle <test>']);
    $subtitleHtml = $withSubtitle->render();
    check(!str_contains($subtitleHtml, 'Subtitle &lt;test&gt;')
        && !str_contains($subtitleHtml, 'class="arrangement__subtitle"'),
        'Subtitle should not be displayed on the arrangement page');
    $arrangement = $withSubtitle;
    check($arrangement->writer() === 'Jerry Bock/Joseph Stein', 'Theasoft production was not matched by BOM-prefixed ProductionId');
    check($app->page('calendar/other')->writer() === 'A <writer>', 'Theasoft CSV quoting or production lookup failed');
    check($app->page('calendar/missing')->writer() === '', 'Unknown Theasoft production unexpectedly matched');
    $connectionForm = new Kirby\Form\Form(fields: ['theasoftid' => $arrangement->blueprint()->field('theasoftid')], model: $arrangement);
    $productionChoices = $connectionForm->field('theasoftid')->getOptions();
    check(in_array('236 – Anatevka (2026/27)', array_column($productionChoices, 'text'), true), 'Panel production choices do not include the title and production information');
    $connectionForm->submit(['theasoftid' => [$productionChoices[1]['value']]]);
    $connectionForm->validate();
    check($connectionForm->toStoredValues()['theasoftid'] === '251', 'Production selector changed the stored ID format');
    $app->impersonate('kirby');
    $createDialog = new Kirby\Panel\PageCreateDialog('pages/calendar', null, 'stmcalendar_arrangement', 'pages/calendar');
    $createModel = $createDialog->model();
    $createForm = new Kirby\Form\Form(fields: ['theasoftid' => $createModel->blueprint()->field('theasoftid')], model: $createModel);
    $createOptions = $createForm->field('theasoftid')->getOptions();
    check(in_array('236', array_column($createOptions, 'value'), true), 'Create dialog did not resolve production choices');
    check(isset($app->page('calendar/missing')->theasoftProductionOptions()['999']), 'Unavailable production selection was lost');
    check(str_contains($app->page('calendar/missing')->theasoftProductionStatus(), '999'), 'Unavailable production was not reported');
    $blueprint = Data::read($plugin . '/blueprints/pages/stmcalendar_arrangement.yml');
    $blueprint['tabs']['connections']['sections']['connectionFields']['fields']['eventimid']['options'] = ['123'];
    $blueprint['tabs']['connections']['sections']['connectionFields']['fields']['eventimproduktion']['options'] = ['42'];
    $panelPage = $arrangement->clone(['blueprint' => $blueprint]);
    $versions = $panelPage->panel()->versions();
    $references = array_filter($versions['latest'], static fn ($key) => str_starts_with($key, 'theasoftref'), ARRAY_FILTER_USE_KEY);
    foreach ($references as $name => $value) {
        check($arrangement->blueprint()->field($name)['disabled'] === true, 'Imported field is editable: ' . $name);
        check($versions['changes'][$name] === $value, 'Theasoft value does not appear in the editable Panel version: ' . $name);
    }
    check($references['theasoftreftitle'] === 'Anatevka' && $references['theasoftrefduration'] === '02:30', 'Panel did not display the imported title or duration');
    check($references['theasoftrefgenre'] === 'Komödie' && $references['theasoftrefbranch'] === 'Schauspiel', 'Panel did not resolve genre and branch separately');
    check($references['theasoftrefdescription'] === 'Description <test>' && str_contains($references['theasoftrefcast'], 'First Person'), 'Panel did not display the imported description or cast');
    check($references['theasoftrefpremieredate'] === '25.11.2026'
        && $references['theasoftrefpremierevenues'] === 'Großes Haus'
        && $references['theasoftrefvenues'] === 'Großes Haus', 'Premiere and venue references included an introduction or cancelled performance');
    $schedule = $references['theasoftrefschedule'];
    check(str_contains($schedule, '19:00–19:20 · Einführung · U17 · normal · #302 (zu #301)')
        && str_contains($schedule, 'ausgefallen · #304')
        && strpos($schedule, '#302') < strpos($schedule, '#301')
        && !str_contains($schedule, '#303'), 'Schedule lost a linked introduction, status, ordering, or production filter');
    $other = $app->page('calendar/other')->theasoftPanelValues();
    check($other['theasoftrefgenre'] === 'Genre nicht verfügbar (999)' && $other['theasoftrefduration'] === '–', 'Missing imported data was not indicated');
    Kirby\Api\Controller\Changes::save($panelPage, ['duration' => 'Editorial duration', 'theasoftrefduration' => 'Forged']);
    $changes = $panelPage->version('changes')->read();
    check($changes['duration'] === 'Editorial duration' && array_intersect_key($changes, $references) === [], 'Arrangement draft stored a read-only reference');
    Kirby\Api\Controller\Changes::publish($panelPage, []);
    $latest = Data::read($arrangement->root() . '/stmcalendar_arrangement.txt');
    check($latest['duration'] === 'Editorial duration' && array_intersect_key($latest, $references) === [], 'Published arrangement stored a read-only reference');
    check($arrangement->theasoftCastOptions() === [
        '10:1' => 'Role <one> – First Person',
        '10:2' => 'Role <one> – Second Person',
    ], 'Basic cast options did not match the production or deduplicate seasons');
    check($app->page('calendar/other')->theasoftCastOptions() === [
        '20:3' => 'Other role – Other Person',
    ], 'Basic cast options leaked between productions');
    $castForm = new Kirby\Form\Form(fields: ['besetzung' => $arrangement->blueprint()->field('besetzung')], model: $arrangement);
    $castOptions = $castForm->field('besetzung')->form()->field('theasoftcast')->getOptions();
    check(array_column($castOptions, 'value') === ['10:1', '10:2'], 'Panel cast select did not resolve production-specific options');
    $castForm->submit(['besetzung' => [
        ['theasoftcast' => '10:1', 'rolle' => '', 'darsteller' => ''],
        ['theasoftcast' => '10:2', 'rolle' => 'Editorial role', 'darsteller' => 'Editorial person'],
        ['rolle' => 'Legacy role', 'darsteller' => 'Legacy person'],
    ]]);
    $castForm->validate();
    $withCast = $arrangement->save($castForm->toStoredValues());
    $cast = $withCast->besetzung()->toStructure()->toArray();
    $cast[] = ['theasoftcast' => '99:99', 'rolle' => '', 'darsteller' => ''];
    $withCast = $withCast->save(['besetzung' => Data::encode($cast, 'yaml')]);
    $missingCastForm = new Kirby\Form\Form(fields: ['besetzung' => $withCast->blueprint()->field('besetzung')], model: $withCast);
    $missingOptions = $missingCastForm->field('besetzung')->form()->field('theasoftcast')->getOptions();
    check(in_array('99:99', array_column($missingOptions, 'value'), true), 'Panel did not preserve an unavailable cast selection');
    $castHtml = $withCast->render();
    check(str_contains($castHtml, '<dt>Role &lt;one&gt;</dt>') && str_contains($castHtml, '<dd>First Person</dd>'), 'Selected Theasoft cast was not rendered safely');
    check(str_contains($castHtml, '<dt>Editorial role</dt>') && str_contains($castHtml, '<dd>Editorial person</dd>'), 'Editorial cast overrides were lost');
    check(str_contains($castHtml, '<dt>Legacy role</dt>') && str_contains($castHtml, '<dd>Legacy person</dd>'), 'Existing manual cast entries were lost');
    check(str_contains($castHtml, 'Theasoft-Zuordnung nicht verfügbar (99:99)'), 'Missing cast selection was silently hidden');
    $arrangement = $withCast;
    $events = $arrangement->children();
    check($events->count() === 3, 'Expected two individually linked events and one production-linked event');
    check($events->find('124-20261127') !== null && $events->find('125-20261127') === null, 'Production linking included the wrong events');
    $event = $events->find('123-20261125');
    check($event->root() === $localRoot, 'Local unlisted folder was not preserved');
    check($event->beschreibung()->value() === 'Local description', 'Local description was lost');
    check($event->time()->value() === '19:30', 'Virtual time is missing');
    check($event->uuid()->id() === 'existing-event-uuid', 'Local UUID changed');
    check($event->file('image.svg') !== null, 'Local file is missing');

    $unsaved = $events->find('123-20261126');
    $uuid = $unsaved->uuid()->id();
    check(!$unsaved->exists(), 'Reading a virtual UUID created a local folder');
    check($unsaved->clone()->uuid()->id() === $uuid, 'Virtual UUID changed on clone');
    check($event->clone()->time()->value() === '19:30', 'Clone lost virtual fields');

    $app->impersonate('kirby');
    $section = $arrangement->blueprint()->section('eventpages');
    check($section->total() === 3 && count($section->data()) === 3, 'Panel Termine section does not list every linked event');
    foreach (array_keys($event->storage()->readVirtual(VersionId::latest(), Language::single())) as $field) {
        if ($field !== 'uuid') {
            check($event->blueprint()->field($field)['disabled'] === true, 'Imported field is editable: ' . $field);
        }
    }
    $event = $event->update([
        'beschreibung' => 'Saved description',
        'event_hide' => true,
        'event_status' => 'zum-letzten-mal',
        'time' => '00:00',
    ]);
    $stored = Data::read($localRoot . '/stmcalendar_arrangement_event.txt');
    check($stored['beschreibung'] === 'Saved description', 'Panel update did not persist description');
    check(($stored['uuid'] ?? null) === 'existing-event-uuid', 'Panel update lost local UUID');
    check(array_intersect(['title', 'eventimid', 'date', 'time'], array_keys($stored)) === [], 'Panel update wrote imported fields');
    check($event->time()->value() === '19:30', 'Panel update lost virtual time');
    check($event->event_hide()->bool(), 'Editable hide toggle was not saved');
    check($stored['event_status'] === 'zum-letzten-mal', 'Editorial event status was not persisted');

    $event->version('changes')->save(['beschreibung' => 'Unpublished description', 'time' => '00:00']);
    $changes = Data::read($localRoot . '/_changes/stmcalendar_arrangement_event.txt');
    check($changes['beschreibung'] === 'Unpublished description' && !isset($changes['time']), 'Changes wrote imported fields');
    check($event->version('changes')->read()['time'] === '19:30', 'Changes lost virtual defaults');

    VersionCache::reset();
    $app->cache('stm.stm-api')->set('eventim-xml', $feed('2030'), 5);
    $reloaded = $arrangement->clone()->children();
    check($reloaded->find('123-20261125')->beschreibung()->value() === 'Saved description', 'Reload lost saved editorial content');
    check($reloaded->find('123-20261125')->time()->value() === '20:30', 'Reload did not refresh Eventim data');
    check($reloaded->find('123-20261125')->event_hide()->bool(), 'Feed refresh lost editorial hide toggle');
    check($reloaded->find('123-20261126')->uuid()->id() === $uuid, 'Virtual UUID changed on reload');

    $savedNewEvent = $reloaded->find('123-20261126')->update(['beschreibung' => 'New local description', 'event_status' => 'wiederaufnahme']);
    $newContent = Data::read($savedNewEvent->root() . '/stmcalendar_arrangement_event.txt');
    check($newContent['beschreibung'] === 'New local description' && $newContent['uuid'] === $uuid, 'First save did not persist editorial content and identity');
    check(array_intersect(['title', 'date', 'time'], array_keys($newContent)) === [], 'First save wrote imported fields');
    check($newContent['event_status'] === 'wiederaufnahme', 'Revival status did not persist on first save');

    $editorialFields = [];
    foreach (['event_status', 'event_merkmale', 'preisgruppen', 'terminreihen', 'abonnements', 'einfuehrung', 'zusatzhinweis'] as $name) {
        $editorialFields[$name] = $savedNewEvent->blueprint()->field($name);
    }
    $editorialForm = new Kirby\Form\Form(fields: $editorialFields, model: $savedNewEvent);
    $editorialForm->submit([
        'event_status' => ['premiere', 'zum-letzten-mal-in-dieser-spielzeit'],
        'event_merkmale' => ['fv', 'audiodeskription'],
        'preisgruppen' => ['PrGr I', 'PrGr VIII'],
        'terminreihen' => ['L1', 'T5'],
        'abonnements' => ['Abo Ü', 'Abo VBK', 'Abo Neu'],
        'einfuehrung' => '18:30',
        'zusatzhinweis' => 'Ein Hinweis',
    ]);
    $editorialForm->validate();
    $savedNewEvent = $savedNewEvent->update($editorialForm->toStoredValues());
    check($savedNewEvent->event_status()->split() === ['premiere', 'zum-letzten-mal-in-dieser-spielzeit'], 'Combined event statuses did not persist');
    check($savedNewEvent->preisgruppen()->split() === ['PrGr I', 'PrGr VIII'], 'Price-group labels did not persist');
    check($savedNewEvent->terminreihen()->split() === ['L1', 'T5'], 'Event series did not persist');
    check($savedNewEvent->event_merkmale()->split() === ['fv', 'audiodeskription'], 'Event characteristics did not persist');
    check($savedNewEvent->abonnements()->split() === ['Abo Ü', 'Abo VBK', 'Abo Neu'], 'Existing or new subscriptions did not persist');
    check($savedNewEvent->einfuehrung()->value() === '18:30:00' && $savedNewEvent->zusatzhinweis()->value() === 'Ein Hinweis', 'Introduction or free-text note did not persist');

    $productionFields = [];
    foreach (['altersempfehlung', 'produktionsmerkmale'] as $name) {
        $productionFields[$name] = $arrangement->blueprint()->field($name);
    }
    $productionForm = new Kirby\Form\Form(fields: $productionFields, model: $arrangement);
    $productionForm->submit(['altersempfehlung' => '18', 'produktionsmerkmale' => ['musical', 'urauffuehrung']]);
    $productionForm->validate();
    $savedProduction = $arrangement->save($productionForm->toStoredValues());
    check($savedProduction->altersempfehlung()->value() === '18', 'Age recommendation did not persist');
    check($savedProduction->produktionsmerkmale()->split() === ['musical', 'urauffuehrung'], 'Production characteristics did not persist');
    $arrangement = $savedProduction;

    $missingArrangement = $app->call('stm/event-page/999/2026-11-25', 'GET');
    check($missingArrangement->code() === 404 && json_decode($missingArrangement->body(), true)['code'] === 'arrangement_required', 'Missing arrangement did not produce the info response');
    $missingDate = $app->call('stm/event-page/123/2026-12-01', 'GET');
    check($missingDate->code() === 404 && json_decode($missingDate->body(), true)['code'] === 'event_not_found', 'Existing arrangement was incorrectly reported as missing');
    $linkedEvent = $app->call('stm/event-page/124/2026-11-27', 'GET');
    check($linkedEvent->code() === 200 && isset(json_decode($linkedEvent->body(), true)['url']), 'Production-linked event route failed');

    $productionOptions = $app->call('stm/eventim-productions', 'GET');
    check($productionOptions->code() === 200 && json_decode($productionOptions->body(), true) === [
        ['value' => '42', 'text' => '42 – Imported title'],
        ['value' => '43', 'text' => '43 – Unrelated production'],
    ], 'Production options did not deduplicate valid IDs and expose the expected labels');
    $productionField = $arrangement->blueprint()->field('eventimproduktion');
    $productionField['options'] = array_column(json_decode($productionOptions->body(), true), 'text', 'value');
    $form = new Kirby\Form\Form(
        fields: ['eventimproduktion' => $productionField],
        model: $arrangement
    );
    $form->submit(['eventimproduktion' => ['42']]);
    $form->validate();
    $savedArrangement = $arrangement->save($form->toStoredValues());
    check($savedArrangement->eventimproduktion()->value() === '42', 'Tags field changed the stored production-ID format');
    check($savedArrangement->children()->count() === 3, 'Tags selection broke production-linked events');

    foreach (['eventimid', 'eventimproduktion'] as $name) {
        $field = $arrangement->blueprint()->field($name);
        $field['options'] = ['42' => 'First ID', '43' => 'Second ID'];
        $limitForm = new Kirby\Form\Form(fields: [$name => $field], model: $arrangement);
        $limitForm->submit([$name => ['42']]);
        check($limitForm->errors() === [], 'Single ID was rejected for ' . $name);
        $limitForm->submit([$name => ['42', '43']]);
        check(isset($limitForm->errors()[$name]['message']['max']), 'Two IDs were accepted for ' . $name);
    }

    echo "PASS: production-linked Termine, read-only imports, editorial fields, mixed content, Panel saves and feed refresh.\n";
} finally {
    if (is_dir($root)) {
        Dir::remove($root);
    }
}
