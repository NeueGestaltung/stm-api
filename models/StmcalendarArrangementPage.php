<?php

use Kirby\Cms\Page;
use Kirby\Cms\Pages;

class StmcalendarArrangementPage extends Page
{

    private static array $productions = [];
    private ?Pages $eventChildren = null;

    private function productions(): array
    {
        if (self::$productions !== []) {
            return self::$productions;
        }

        $file = kirby()->root('index') . '/theaexport/productions.csv';

        if (!file_exists($file)) {
            return self::$productions = [];
        }

        $handle = fopen($file, 'r');
        $header = fgetcsv($handle);

        if ($header === false) {
            return self::$productions = [];
        }

        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);

        $rows = [];

        while (($data = fgetcsv($handle)) !== false) {
            if (count($data) !== count($header)) {
                continue;
            }

            $row = array_combine($header, $data);

            $id = trim($row['theasoftid'] ?? $row['TheasoftId'] ?? $row['ProductionId'] ?? '');

            if ($id !== '') {
                $rows[$id] = $row;
            }
        }

        fclose($handle);


        return self::$productions = $rows;


    }

    private function productionByTheasoftId(string $id): ?array
    {
        return $this->productions()[$id] ?? null;
    }

    public function writer(): string
    {
        $theasoftId = $this->theasoftid()->value() ?? '';

        if ($theasoftId === '') {
            return '';
        }

        $production = $this->productionByTheasoftId($theasoftId);
        return trim($production['Writer'] ?? '');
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
