<?php
$programmePage = page('page://stm2026spielplan');
$programme = $programmePage?->programme();

if ($programme && $programme['available']) {
    foreach ($programme['events'] as $event) {
        if ($event['event_page_id'] === $page->id()) {
            $url = $programmePage->url() . '?monat=' . $event['start']->format('Y-m') . '#' . $event['anchor'];
            kirby()->response()->redirect($url);
            return;
        }
    }
}

kirby()->response()->code($programme && $programme['available'] ? 404 : 503);
?>
<?php snippet('layout', slots: true) ?>
<?php slot() ?>
  <p><?= esc(t('stm.arrangement.eventUnavailable', 'Dieser Termin ist derzeit nicht im Spielplan verfügbar.')) ?></p>
<?php endslot() ?>
<?php endsnippet() ?>
