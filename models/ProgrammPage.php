<?php

use Kirby\Cms\Page;
use Kirby\Http\Remote;

final class ProgrammPage extends Page
{
    protected ?array $programme = null;

    public function programme(): array
    {
        if ($this->programme !== null) {
            return $this->programme;
        }

        $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin'));
        $cache = $this->kirby()->cache('stm.stm-api');
        $source = $cache->get('eventim-xml');
        $fresh = $source === null;

        if ($fresh && !$cache->get('programm-feed-error')) {
            try {
                $response = Remote::get(
                    'https://ticket.staatstheater-mainz.de/eventim.webshop/export/export',
                    ['encoding' => '', 'timeout' => 10]
                );
                if ($response->code() === 200) {
                    $source = $response->content();
                }
            } catch (Exception $exception) {
                error_log('Spielplan: Eventim request failed: ' . $exception->getMessage());
                $cache->set('programm-feed-error', true, 1);
            }
        }

        $xml = $source ? @simplexml_load_string($source, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA) : false;
        if ($xml === false || $xml->getName() !== 'eventiminhouseweb') {
            if (!$cache->get('programm-feed-error')) {
                error_log('Spielplan: Eventim export unavailable or invalid.');
                $cache->set('programm-feed-error', true, 1);
            }
            return $this->programme = ['now' => $now, 'events' => [], 'available' => false];
        }
        if ($fresh) {
            $cache->set('eventim-xml', $source, 5);
        }

        $arrangements = [];
        $productions = [];
        foreach ($this->site()->index()->filterBy('intendedTemplate', 'stmcalendar_arrangement') as $arrangement) {
            foreach ($arrangement->eventimid()->split() as $id) {
                $arrangements[$id] = $arrangement;
            }
            $productionId = trim($arrangement->eventimproduktion()->value() ?? '');
            if ($productionId !== '') {
                $productions[$productionId] = $arrangement;
            }
        }

        $genres = [1 => 'Musiktheater', 4 => 'Tanz', 10 => 'Schauspiel', 12 => 'justmainz', 22 => 'Konzert'];
        $genreGroups = [1 => 'oper', 4 => 'tanz', 10 => 'schauspiel', 12 => 'just', 22 => 'konzert'];
        $today = $now->format('Y-m-d');
        $events = [];
        foreach ($xml->veranstaltung as $event) {
            $id = trim((string)$event['id']);
            $date = trim((string)$event->datum);
            $time = trim((string)$event->veranstaltungsbeginn);
            if ($time === '') {
                continue;
            }
            $time = str_pad($time, 4, '0', STR_PAD_LEFT);
            $start = DateTimeImmutable::createFromFormat('!d.m.Y Hi', "$date $time", $now->getTimezone());
            $title = trim((string)$event->titel);
            if ($id === '' || $title === '' || !$start || $start->format('d.m.Y Hi') !== "$date $time") {
                continue;
            }
            if ($start->format('Y-m-d') < $today) {
                continue;
            }

            $capacity = (int)$event->kapazitaet;
            $free = (int)$event->absolutfreieplaetze;
            $status = trim((string)$event->status);
            $soldOut = $status === '0' || (isset($event->absolutfreieplaetze) && $free === 0);
            $low = $status === '1' || ($capacity > 0 && $free / $capacity < 0.1);
            $production = trim((string)$event->produktion);
            $arrangement = $arrangements[$id] ?? $productions[$production] ?? null;
            $eventPage = $arrangement?->children()->find($id . '-' . $start->format('Ymd'));
            $ticket = trim((string)$event->ticketlink);
            if (!filter_var($ticket, FILTER_VALIDATE_URL) || !in_array(parse_url($ticket, PHP_URL_SCHEME), ['http', 'https'], true)) {
                $ticket = ctype_digit($production) && (int)$production > 0
                    ? 'https://ticket.staatstheater-mainz.de/eventim.webshop/webticket/shop?production=' . $production
                    : null;
            }

            $venue = trim((string)$event->spielort);
            $genre = trim((string)$event->genre) ?: ($genres[(string)$event->kunstgattung] ?? '');
            $genreGroup = $genreGroups[(string)$event->kunstgattung] ?? match (mb_strtolower($genre)) {
                'oper', 'musiktheater' => 'oper',
                'tanz', 'tanztheater' => 'tanz',
                'schauspiel' => 'schauspiel',
                'konzert' => 'konzert',
                'just', 'justmainz' => 'just',
                default => '',
            };
            $events[] = [
                'start' => $start,
                'anchor' => 'event-' . hash('sha256', $id . '-' . $start->format('Ymd')),
                'event_page_id' => $eventPage?->id(),
                'title' => $title,
                'url' => $arrangement?->url(),
                'venue' => $venue === 'U 17' ? 'U17' : $venue,
                'genre' => $genre,
                'genre_group' => $genreGroup,
                'ticket' => $soldOut ? null : $ticket,
                'status' => $soldOut ? 'Ausverkauft' : ($low ? 'Letzte Tickets' : ''),
                'event_status' => $eventPage?->event_status()->split() ?? [],
                'event_merkmale' => $eventPage?->event_merkmale()->split() ?? [],
                'preisgruppen' => $eventPage?->preisgruppen()->split() ?? [],
                'terminreihen' => $eventPage?->terminreihen()->split() ?? [],
                'abonnements' => $eventPage?->abonnements()->split() ?? [],
                'einfuehrung' => $eventPage?->einfuehrung()->toDate('H:i') ?? '',
                'zusatzhinweis' => $eventPage?->zusatzhinweis()->value() ?? '',
                'altersempfehlung' => $arrangement?->altersempfehlung()->value() ?? '',
                'produktionsmerkmale' => $arrangement?->produktionsmerkmale()->split() ?? [],
            ];
        }

        usort($events, static fn ($a, $b) => $a['start'] <=> $b['start']);
        return $this->programme = ['now' => $now, 'events' => $events, 'available' => true];
    }
}
