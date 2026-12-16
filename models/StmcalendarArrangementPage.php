<?php

use Kirby\Cms\Page;
use Kirby\Cms\Pages;
use Stm\Api\ArrangementPanel;

class StmcalendarArrangementPage extends Page
{

    private static array $productions = [];
    private static array $theasoftTables = [];
    private ?Pages $eventChildren = null;
    private ?array $theasoftCast = null;
    private array $theasoftSchedules = [];

    public static function overviewCategoryOptions(): array
    {
        return [
            'schauspiel' => 'Schauspiel',
            'tanz' => 'Tanz',
            'oper' => 'Musiktheater',
            'konzert' => 'Konzert',
            'just' => 'JUST',
        ];
    }

    public function displayOverviewCategories(): array
    {
        $categories = $this->overviewCategories()->split();
        if ($categories !== []) {
            return $categories;
        }

        return match ($this->theasoftProductionValue('GenreId')) {
            '3', '17' => ['schauspiel'],
            '31' => ['oper'],
            '32' => ['konzert'],
            '33' => ['tanz'],
            default => [],
        };
    }

    public function displayOverviewGenre(?array $categories = null): string
    {
        $options = $categories ?? self::overviewCategoryOptions();
        $manualCategories = array_intersect_key($options, array_flip($this->overviewCategories()->split()));
        return $this->editorialOr('overviewGenre', fn (): string =>
            implode(', ', $manualCategories) ?: $this->theasoftGenreName()
        );
    }

    public function displayStageHeading(): string
    {
        return $this->editorialOr('stageHeading', function (): string {
            $title = $this->theasoftProductionValue('Title');
            return $title !== '' ? $title : ($this->title()->value() ?? '');
        });
    }

    public function displayStageAuthor(): string
    {
        return $this->editorialOr('stageAuthor', $this->writer(...));
    }

    public function displayOverviewAuthor(): string
    {
        return $this->editorialOr('overviewAuthor', $this->writer(...));
    }

    public function displayGenre(): string
    {
        return $this->editorialOr('genre', $this->theasoftGenreName(...));
    }

    public function displayDuration(): string
    {
        return $this->editorialOr('duration', fn (): string => $this->theasoftProductionValue('DefaultPerformanceDuration'));
    }

    public function displayPerformanceVenue(): string
    {
        return $this->editorialOr('performanceVenue', fn (): string => $this->publicScheduleValue('venues'));
    }

    public function displayPremiereDate(): string
    {
        return $this->editorialOr('premiereDate', fn (): string => $this->publicScheduleValue('premiereDate'));
    }

    public function displayPremiereVenues(): string
    {
        return $this->editorialOr('premiereVenues', fn (): string => $this->publicScheduleValue('premiereVenues'));
    }

    public function displayDescriptionHtml(): string
    {
        if ($this->editorialText('beschreibung') !== '') {
            return $this->beschreibung()->kt();
        }

        $description = $this->theasoftProductionValue('Description');
        return $description !== '' ? '<p>' . nl2br(esc($description), false) . '</p>' : '';
    }

    private function editorialText(string $field): string
    {
        return trim($this->content()->get($field)->value() ?? '');
    }

    private function editorialOr(string $field, callable $fallback): string
    {
        $text = $this->editorialText($field);
        return $text !== '' ? $text : $fallback();
    }

    public function panel(): ArrangementPanel
    {
        return new ArrangementPanel($this);
    }

    public function contentFileData(array $data, ?string $languageCode = null): array
    {
        // Disabled fields are still part of Kirby's version payload.
        return parent::contentFileData(array_filter(
            $data,
            static fn (string $key): bool => !str_starts_with($key, 'theasoftref'),
            ARRAY_FILTER_USE_KEY
        ), $languageCode);
    }

    private function readTheasoftCsv(string $file, array $requiredColumns): array
    {
        $handle = @fopen($file, 'r');
        if ($handle === false) {
            error_log('Theasoft: Unable to open ' . $file);
            return [];
        }

        if (fread($handle, 3) !== "\xEF\xBB\xBF") {
            rewind($handle);
        }
        $header = fgetcsv($handle, 0, ',', '"', '');

        if ($header === false) {
            fclose($handle);
            error_log('Theasoft: Unable to read CSV header in ' . $file);
            return [];
        }
        if (array_diff($requiredColumns, $header) !== []) {
            fclose($handle);
            error_log('Theasoft: Missing required columns in ' . $file);
            return [];
        }

        $rows = [];
        while (($data = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            if (count($data) !== count($header)) {
                error_log('Theasoft: Invalid CSV row in ' . $file);
                continue;
            }
            $rows[] = array_combine($header, $data);
        }
        fclose($handle);

        return $rows;
    }

    private function productions(): array
    {
        $file = kirby()->root('index') . '/theaexport/productions.csv';
        if (array_key_exists($file, self::$productions)) {
            return self::$productions[$file];
        }

        $rows = [];
        foreach ($this->readTheasoftCsv($file, []) as $row) {
            $id = trim($row['theasoftid'] ?? $row['TheasoftId'] ?? $row['ProductionId'] ?? '');
            if ($id !== '') {
                $rows[$id] = $row;
            }
        }

        return self::$productions[$file] = $rows;
    }

    private function productionByTheasoftId(string $id): ?array
    {
        return $this->productions()[$id] ?? null;
    }

    private function linkedTheasoftProduction(): ?array
    {
        $id = trim($this->theasoftid()->value() ?? '');
        return $id !== '' ? $this->productionByTheasoftId($id) : null;
    }

    private function theasoftProductionValue(string $column): string
    {
        return trim($this->linkedTheasoftProduction()[$column] ?? '');
    }

    public function theasoftProductionOptions(): array
    {
        $options = [];
        foreach ($this->productions() as $id => $production) {
            $title = trim($production['Title'] ?? '') ?: trim($production['InternalTitle'] ?? '');
            $info = trim($production['ProductionInfo'] ?? '');
            $options[$id] = $id . ($title !== '' ? ' – ' . $title : '')
                . ($info !== '' ? ' (' . $info . ')' : '');
        }

        $id = trim($this->theasoftid()->value() ?? '');
        if ($id !== '' && !isset($options[$id])) {
            $options[$id] = 'Theasoft-Produktion nicht verfügbar (' . $id . ')';
        }
        return $options;
    }

    public function theasoftProductionStatus(): string
    {
        $id = trim($this->theasoftid()->value() ?? '');
        if ($id === '') {
            return 'Bitte unter Verknüpfungen eine Theasoft-Produktion auswählen und die Seite speichern.';
        }
        if ($this->productionByTheasoftId($id) === null) {
            return 'Die gewählte Theasoft-Produktion ist im Export nicht verfügbar: ' . $id;
        }
        return 'Daten aus dem aktuellen Theasoft-Export. Redaktionelle Felder werden nicht überschrieben.';
    }

    private function theasoftIndex(string $file, string $key, array $columns): array
    {
        $path = $this->kirby()->root('index') . '/theaexport/' . $file . '.csv';
        return self::$theasoftTables[$path] ??= array_column($this->readTheasoftCsv(
            $path,
            [$key, ...$columns]
        ), null, $key);
    }

    private function theasoftGenre(): ?array
    {
        $id = $this->theasoftProductionValue('GenreId');
        return $id !== '' ? ($this->theasoftIndex('genres', 'GenreId', ['Name', 'BranchId'])[$id] ?? null) : null;
    }

    private function theasoftGenreName(): string
    {
        $name = trim($this->theasoftGenre()['Name'] ?? '');
        return $name === '0' ? '' : $name;
    }

    public function theasoftPanelValues(): array
    {
        $id = trim($this->theasoftid()->value() ?? '');
        $production = $id !== '' ? $this->productionByTheasoftId($id) : null;
        $value = static fn (string $column): string => trim($production[$column] ?? '');
        $genreId = $value('GenreId');
        $genre = $this->theasoftGenre();
        $branchId = $genre['BranchId'] ?? '';
        $branch = $branchId !== '' && $branchId !== '0'
            ? $this->theasoftIndex('branches', 'BranchId', ['Name'])[$branchId]['Name'] ?? ''
            : '';

        $schedule = $production === null ? [] : $this->theasoftSchedule($id);
        $cast = $production === null ? [] : $this->theasoftCast();
        return array_map(static fn (string $value): string => $value !== '' ? $value : '–', [
            'theasoftreftitle' => $value('Title'),
            'theasoftrefinternaltitle' => $value('InternalTitle'),
            'theasoftrefproductioninfo' => $value('ProductionInfo'),
            'theasoftrefwriter' => $value('Writer'),
            'theasoftrefoverviewwriter' => $value('Writer'),
            'theasoftrefduration' => $value('DefaultPerformanceDuration'),
            'theasoftrefdescription' => $value('Description'),
            'theasoftrefgenre' => $genre['Name'] ?? ($genreId !== '' ? 'Genre nicht verfügbar (' . $genreId . ')' : ''),
            'theasoftrefbranch' => $branch,
            'theasoftrefcast' => implode("\n", array_map(
                static fn (array $entry): string => ($entry['role'] !== '' ? $entry['role'] . ' – ' : '') . $entry['person'],
                $cast
            )),
            'theasoftrefvenues' => $schedule['venues'] ?? '',
            'theasoftrefpremieredate' => $schedule['premiereDate'] ?? '',
            'theasoftrefpremierevenues' => $schedule['premiereVenues'] ?? '',
            'theasoftrefschedule' => $schedule['text'] ?? '',
        ]);
    }

    private function publicScheduleValue(string $field): string
    {
        $id = trim($this->theasoftid()->value() ?? '');
        if ($this->linkedTheasoftProduction() === null) {
            return '';
        }
        $schedule = $this->theasoftSchedules[$id] ??= $this->theasoftSchedule($id, publicOnly: true);
        return $schedule[$field] ?? '';
    }

    private function theasoftSchedule(string $productionId, bool $publicOnly = false): array
    {
        $activities = $this->theasoftIndex('activities', 'ActivityId', [
            'ProductionId', 'ParentActivityId', 'ActivityTypeId', 'StageId', 'Date',
            'StartTime', 'EndTime', 'ActivityStatusId',
        ]);
        $productionActivities = array_filter($activities, static fn (array $activity): bool =>
            $activity['ProductionId'] === $productionId
            && (!$publicOnly || ($activity['PublishInWeb'] ?? '') === '1')
        );
        if ($productionActivities === []) {
            return [];
        }

        $linked = $publicOnly ? [] : array_filter($activities, static fn (array $activity): bool =>
            isset($productionActivities[$activity['ParentActivityId']])
        );
        $schedule = $productionActivities + $linked;
        uasort($schedule, static fn (array $a, array $b): int =>
            [$a['Date'], $a['StartTime'], $a['ActivityId']] <=> [$b['Date'], $b['StartTime'], $b['ActivityId']]
        );

        $types = $this->theasoftIndex('activitytypes', 'ActivityTypeId', ['Name', 'IsPerformance', 'IsPremiere']);
        $stages = $this->theasoftIndex('stages', 'StageId', ['Name']);
        $statuses = $this->theasoftIndex('activityStatus', 'ActivityStatusId', ['Name', 'StatusType']);
        $venues = $premiereDates = $premiereVenues = $lines = [];
        foreach ($schedule as $activityId => $activity) {
            $stageId = $activity['StageId'];
            $typeId = $activity['ActivityTypeId'];
            $statusId = $activity['ActivityStatusId'];
            $type = $types[$typeId] ?? [];
            $status = $statuses[$statusId] ?? [];
            $venue = $stages[$stageId]['Name'] ?? '';
            $date = $activity['Date'];
            $displayDate = preg_replace('/^(\d{4})-(\d{2})-(\d{2})$/D', '$3.$2.$1', $date);
            $start = $activity['StartTime'];
            $end = $activity['EndTime'];
            $time = $start . ($end !== '' ? '–' . $end : '');
            $parentId = $activity['ParentActivityId'];
            if (!$publicOnly) {
                $lines[] = $displayDate . ' · ' . $time . ' · ' . ($type['Name'] ?? 'Typ ' . $typeId)
                    . ' · ' . ($venue !== '' ? $venue : 'Spielort ' . $stageId)
                    . ' · ' . ($status['Name'] ?? 'Status ' . $statusId) . ' · #' . $activityId
                    . (isset($schedule[$parentId]) ? ' (zu #' . $parentId . ')' : '');
            }

            $statusType = $status['StatusType'] ?? '';
            if (!isset($productionActivities[$activityId]) || ($type['IsPerformance'] ?? '') !== '1'
                || ($publicOnly && !in_array($statusType, ['normal', 'fixed'], true))
                || in_array($statusType, ['canceled', 'canceledrequest', 'canceledExtern'], true)) {
                continue;
            }
            if ($venue !== '') {
                $venues[$stageId] = $venue;
            }
            if (($type['IsPremiere'] ?? '') === '1') {
                $premiereDates[$date] = $displayDate;
                if ($venue !== '') {
                    $premiereVenues[$stageId] = $venue;
                }
            }
        }
        return [
            'venues' => implode(', ', array_unique($venues)),
            'premiereDate' => implode(', ', $premiereDates),
            'premiereVenues' => implode(', ', array_unique($premiereVenues)),
            'text' => implode("\n", $lines),
        ];
    }

    public function writer(): string
    {
        return $this->theasoftProductionValue('Writer');
    }

    public function theasoftPublicCast(): array
    {
        return $this->theasoftProductionValue('PublishCast') === '1' ? array_values($this->theasoftCast()) : [];
    }

    public function theasoftCast(): array
    {
        if ($this->theasoftCast !== null) {
            return $this->theasoftCast;
        }

        $this->theasoftCast = [];
        $productionId = trim($this->theasoftid()->value() ?? '');
        if ($productionId === '') {
            return $this->theasoftCast;
        }

        $directory = kirby()->root('index') . '/' . trim(
            (string) option('stm.stm-api.theasoft-cast-directory', 'theaexport'),
            '/'
        );
        $roles = [];
        foreach ($this->readTheasoftCsv($directory . '/roles.csv', ['RoleId', 'ProductionId', 'Name']) as $row) {
            if (trim($row['ProductionId']) === $productionId && trim($row['RoleId']) !== '') {
                $roles[trim($row['RoleId'])] = trim($row['Name']);
            }
        }
        if ($roles === []) {
            return $this->theasoftCast;
        }

        $persons = [];
        foreach ($this->readTheasoftCsv($directory . '/persons.csv', ['PersonId', 'FirstName', 'LastName']) as $row) {
            $persons[trim($row['PersonId'])] = trim(trim($row['FirstName']) . ' ' . trim($row['LastName']));
        }
        foreach ($this->readTheasoftCsv($directory . '/basiccasts.csv', ['RoleId', 'PersonId1', 'PersonId2', 'PersonId3', 'PersonId4']) as $row) {
            $roleId = trim($row['RoleId']);
            if (!isset($roles[$roleId])) {
                continue;
            }
            foreach (['PersonId1', 'PersonId2', 'PersonId3', 'PersonId4'] as $column) {
                $personId = trim($row[$column]);
                if ($personId === '' || !isset($persons[$personId]) || $persons[$personId] === '') {
                    continue;
                }
                $this->theasoftCast[$roleId . ':' . $personId] = [
                    'role' => $roles[$roleId],
                    'person' => $persons[$personId],
                ];
            }
        }
        return $this->theasoftCast;
    }

    public function theasoftCastOptions(): array
    {
        $options = [];
        foreach ($this->theasoftCast() as $id => $cast) {
            $options[$id] = $cast['role'] . ' – ' . $cast['person'];
        }
        foreach ($this->besetzung()->toStructure() as $entry) {
            $id = $entry->theasoftcast()->value() ?? '';
            if ($id !== '' && !isset($options[$id])) {
                $options[$id] = 'Theasoft-Zuordnung nicht verfügbar (' . $id . ')';
            }
        }
        return $options;
    }

    public function children(): Pages
    {     
        if ($this->eventChildren instanceof Pages) {
            return $this->eventChildren;
        }

        $children = parent::children();
        $eventimIds = $this->eventimid()->split();
        $productionId = trim($this->eventimproduktion()->value() ?? '');

        if (empty($eventimIds) && $productionId === '') {
            return $this->eventChildren = $children;
        }

        // Re-use the shared cache so no extra upstream request is needed
        $cache  = kirby()->cache('stm.stm-api');
        $xmlStr = $cache->get('eventim-xml');
        $fresh = $xmlStr === null;

        if ($xmlStr === null) {
            if ($cache->get('programm-feed-error')) {
                return $this->eventChildren = $children;
            }

            try {
                $remote = \Kirby\Http\Remote::get(
                    'https://ticket.staatstheater-mainz.de/eventim.webshop/export/export',
                    ['timeout' => 10]
                );
            } catch (Exception $exception) {
                error_log('Arrangement: Eventim request failed: ' . $exception->getMessage());
                $cache->set('programm-feed-error', true, 1);
                return $this->eventChildren = $children;
            }
            if ($remote->code() !== 200) {
                error_log('Arrangement: Eventim export unavailable.');
                $cache->set('programm-feed-error', true, 1);
                return $this->eventChildren = $children;
            }

            $xmlStr = $remote->content();
        }

        $xml = @simplexml_load_string($xmlStr, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        if ($xml === false || $xml->getName() !== 'eventiminhouseweb') {
            if (!$cache->get('programm-feed-error')) {
                error_log('Arrangement: Eventim export invalid.');
                $cache->set('programm-feed-error', true, 1);
            }
            return $this->eventChildren = $children;
        }
        if ($fresh) {
            $cache->set('eventim-xml', $xmlStr, 5);
        }

        $pages = new Pages();
        $localPages = [];
        foreach ($children as $child) {
            $localPages[$child->slug()] = $child;
        }

        foreach ($xml->veranstaltung ?? [] as $v) {
            $id = (string) ($v->attributes()['id'] ?? ''); 

            if ($id === '' || (
                !in_array($id, $eventimIds, true) &&
                ($productionId === '' || trim((string)$v->produktion) !== $productionId)
            )) {
                continue;
            }

            // Parse date: DD.MM.YYYY → YYYY-MM-DD
            $datum    = trim((string) ($v->datum ?? ''));
            [$d, $mo, $y] = explode('.', $datum . '..');
            $date     = "{$y}-{$mo}-{$d}";

            // Parse begin time: HHMM → HH:MM
            $rawTime = str_pad(trim((string) ($v->veranstaltungsbeginn ?? '')), 4, '0', STR_PAD_LEFT);
            $time    = substr($rawTime, 0, 2) . ':' . substr($rawTime, 2);

            // Parse Einlass time (optional)
            $rawEinlass = trim((string) ($v->einlass ?? ''));
            $einlass    = '';
            if ($rawEinlass !== '') {
                $p       = str_pad($rawEinlass, 4, '0', STR_PAD_LEFT);
                $einlass = substr($p, 0, 2) . ':' . substr($p, 2);
            }

            // Slug: eventimid + date so the same ID on different days gets unique slugs
            $slug = $id . '-' . str_replace('-', '', $date);
            $localPage = $localPages[$slug] ?? null;

            $page = Page::factory([
                'slug'     => $slug,
                'template' => 'stmcalendar_arrangement_event',
                'model'    => 'stmcalendar_arrangement_event',
                'parent'   => $this,
                'num'      => $localPage ? $localPage->num() : 0,
                'root'     => $localPage?->root(),
                'virtualContent' => [
                    'title'        => $date . " - " . trim((string) ($v->titel ?? $id)),
                    'eventimid'    => $id,
                    'date'         => $date,
                    'time'         => $time,
                    'einlass'      => $einlass,
                    'spielort'     => trim((string) ($v->spielort ?? '')),
                    'untertitel'   => trim((string) ($v->untertitel ?? '')),
                    'genre'        => trim((string) ($v->genre ?? '')),
                    'veranstalter' => trim((string) ($v->veranstalter ?? '')),
                    'ticketlink'   => trim((string) ($v->ticketlink ?? $v->vorverkauf ?? '')),
                    'kapazitaet'   => trim((string) ($v->kapazitaet ?? '')),
                    'freieplaetze' => trim((string) ($v->absolutfreieplaetze ?? '')),
                    'apistatus'    => trim((string) ($v->status ?? '')),
                    'spielstaette' => trim((string) ($v->spielstaette ?? '')),
                    'produktion'   => trim((string) ($v->produktion ?? '')),
                    'kunstgattung' => trim((string) ($v->kunstgattung ?? '')),
                    'cmsveranstnr' => trim((string) ($v->cmsveranstnr ?? '')),
                    'zusatzleistung' => trim((string) ($v->zusatzleistung ?? '')),
                    'zusatzleistungfreieplaetze' => trim((string) ($v->zusatzleistungfreieplaetze ?? '')),
                    'preiskategorie' => trim((string) ($v->preiskategorie ?? '')),
                    'hinweis'      => trim((string) ($v->hinweis ?? '')),
                    'eventimdata'  => $v->asXML(),
                ],
            ]);

            $pages->add($page);
        }

        $this->children = $this->eventChildren = $children->merge($pages);
        return $this->eventChildren;
    }
}
