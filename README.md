# stm-api

A Kirby 5 plugin that connects Eventim event data with editorial arrangement
pages and the Staatstheater Mainz programme. It also reads selected production
metadata from a local Theasoft CSV export.

## Data sources

### Eventim

The plugin fetches the Eventim XML export from:

`https://ticket.staatstheater-mainz.de/eventim.webshop/export/export`

The XML is cached in Kirby's `stm.stm-api` cache under `eventim-xml` for five
minutes. The calendar page, arrangement pages, Panel calendar block, and API
routes reuse this cached export.

The programme page waits up to ten seconds for Eventim when the XML cache is
empty. It also caches its computed programme result on the page instance for
the current request, avoiding repeated XML parsing and event normalization.
Failed requests retain the existing one-minute retry cooldown.

Eventim supplies event dates, times, venue, title, ticket URL, capacity, free
places, and status. Ticket status is displayed as:

- **Sold out** when the API status is `0` or no free places remain.
- **Last tickets** when the API status is `1` or fewer than 10% of capacity
  remains.
- **Available** otherwise.

### Theasoft

The plugin does **not** make a live request to Theasoft. Supply or synchronize
the CSV export separately in `<Kirby index root>/theaexport/`. The arrangement
model reads `productions.csv`, `genres.csv`, `branches.csv`, `roles.csv`,
`persons.csv`, `basiccasts.csv`, `activities.csv`, `activitytypes.csv`,
`activityStatus.csv` and `stages.csv`. In Verknüpfungen, select a production
by title or ID and save the page; the ID is separate from the Eventim
production ID. Existing IDs are preserved even if the corresponding production
is no longer in the export.

The Panel shows disabled Theasoft reference fields next to editorial fields
in Inhalt and Übersicht. Verknüpfungen has the internal title and production
information. Termine shows the Theasoft schedule next to Eventim, including
activity types, statuses and linked introductions. They are separate lists:
there is no automatic match to individual Eventim events. The premiere and
venue references are derived from performances in the export, not from
introductions or cancelled dates. A dash indicates missing data. The cast
aggregates the available basic-cast entries across exported seasons; it is
not performance-specific.

The references are not saved to the arrangement. On the website, manually
entered values take precedence. Empty fields can fall back to the linked
production's stage title, author, duration, description and genre. The
overview filters also use known Theasoft genres when no categories are
selected. A blank editorial cast uses the basic cast only when `PublishCast`
is `1`; explicit cast selections still work. Venue and premiere references
are used as defaults only for confirmed performances with activity
`PublishInWeb` set to `1`. The export schedule itself stays in the Panel;
Eventim remains the source of event listings and tickets. A missing production or genre is identified in
the Panel. Production ID columns named `theasoftid`, `TheasoftId`, or
`ProductionId` are supported. The optional
`stm.stm-api.theasoft-cast-directory` setting changes the location of the
roles, persons and basic-cast files relative to the index root.

## How programme content is assembled

1. Create a page with the `stmcalendar` template.
2. Create arrangement pages under it with the `stmcalendar_arrangement`
   template. Select at most one Eventim event ID and one Eventim production ID
   and, where available, select a Theasoft production.
   To include every performance of a production, set `eventimproduktion` to
   its Eventim production ID. Individual `eventimid` selections still work
   alongside this; event IDs identify individual dates and can disappear
   from the feed after the performance.
3. The Eventim ID field in the Panel is populated by the plugin's
   `/stm/eventim-ids` endpoint. The production-ID field is a single-value tags
   selector populated by `/stm/eventim-productions`; options show
   `{production ID} – {title}` and deduplicate dates of the same production.
4. On an arrangement page, the page model matches the configured Eventim IDs
   against the XML feed and creates virtual event child pages. These event
   pages use mixed storage: dates, times, venues, and ticket data come from
   Eventim in memory, while the editable event description and files are
   stored locally. Matching uses the existing `{eventim-id}-{YYYYMMDD}` slug
   and preserves the local folder. Local fields take precedence over virtual
   defaults, as in Kirby's
   [merging content sources guide](https://getkirby.com/docs/guide/virtual-content/merging-virtual-and-local-content).
   Saving an event excludes imported fields from both published content and
   unpublished changes. Unsaved events have deterministic UUIDs; existing
   local UUIDs are preserved. The arrangement's Panel page section lists these
   generated event pages and does not allow creating manual entries.
   All imported fields are disabled in the event blueprint; the full original
   event XML is also shown read-only. Editors can save `event_hide` and multiple
   event statuses alongside the description. Existing single statuses remain
   valid; the programme displays selected statuses as tags and the premiere
   filter matches any event with a premiere status. Neither `event_hide` nor
   a cancellation status changes public visibility or ticket availability yet.
   Event characteristics, price groups, series, subscriptions, introduction
   time and a free-text note are also editable. Enter new subscriptions with
   the `Abo ` prefix. The programme displays these as icons or badges with
   tooltips; subscriptions without an SVG use a text badge.
5. Arrangement fields are grouped in the Panel under Inhalt, Übersicht,
   Termine and Verknüpfungen. The optional Untertitel appears in arrangement
   overviews, but not on the arrangement page. Editorial fields—description, cast, credits,
   and Theasoft writer—are combined with the generated event dates by the
   `stmcalendar_arrangement` template. The programme also shows age
   recommendations and premiere classifications as icons.
   The arrangement opens with a full-height stage. Its media (an
   image or video), heading (including line breaks), and author text can be set
   under Inhalt; they fall back to the overview image, Theasoft title (or page
   title if unavailable), and Theasoft writer. For a video, the overview image is its poster and fallback. The video
   loops and starts muted when visible; reduced-motion users can
   start it manually. Play/pause and sound controls appear on the stage.
   From 1024px, separate desktop stage heading and author fields can override
   the mobile text; when empty, they fall back to the mobile text.
   The stage text scales down on shorter viewports; unusually long text can
   extend the stage beyond the viewport to keep the heading and author separate.
   Scrolling snaps between the stage and the compact title bar, which stays
   at the top while scrolling the arrangement details. The stage at 1440px
   and above provisionally extends the smaller desktop design.
   The mobile recommendation cards show the overview genre or selected categories.
   The close control goes back for same-site visits and otherwise links home;
   browsers without the Navigation API return to the same-site referrer instead.
   The mobile details can include a version, duration, venue, cast, sensitive
   content, visitor information, links, gallery, press quotes and selected
   related arrangements. Empty optional sections are omitted.
   Multiple press quotes and, below 1024px, related arrangements can be swiped
   or dragged horizontally, or selected with the dots; they snap to each item.
   With more than three related arrangements, recommendations loop endlessly
   when swiped or dragged, including on desktop. Three or fewer retain the desktop grid.
   Selecting a gallery image opens the full vertical image list at that image;
   the expanded list stays open. Optional copyright credits can be entered in
   each image's file settings and are shown beneath that image.
   The gallery display can alternatively be set to an immediately visible
   horizontal slider per arrangement.
   The optional "Dank an Förderer" textarea renders text and uploaded logo images
   below the calendar. Leave it empty to omit the sponsor section.
   From 1280px, press quotes also have previous/next arrows. The gallery is
   centered at a maximum width of 712px, increasing to 906px at 1440px.
   At 1920px and wider, arrangement content is centered at a maximum width
   of 1648px.
   An optional teaser appears before the description; on mobile, “weiterlesen”
   reveals the description beneath it. Without a teaser the existing automatic
   description preview remains in use. From 1440px the full description is shown.
   Performance dates reuse the programme's linked Eventim data, status tags and tickets.
   Arrangement calendars trim outer text leading while preserving title/time line
   spacing, with 16px mobile and 24px tablet gaps before ticket links.
   The restaurant notice is enabled by default and can be disabled per page.
6. The `programm` page template uses the `ProgrammPage` model to normalize and
   list upcoming performances. It links events to arrangements by Eventim ID
   or production ID and displays editorial tags, ticket links and availability.
   Opening an event's frontend URL redirects to its month and highlights the
   matching performance in the programme. Events absent from the programme
   show an unavailable message instead.
   Its programme filters combine selected genres and venues with OR within each
   group and AND across groups, premiere, and last-ticket filters. The Oper
   filter includes Eventim's Musiktheater category. The Datum calendar jumps
   to a day with performances matching the active filters; its dates update
   when filters change. Filter selections are retained when changing months and stored
   in the URL. With JavaScript enabled, changing a filter updates the results
   without reloading the page; the form also works without JavaScript.
7. The separate `stmcalendar` template also lists future events from the full
   Eventim feed, grouped by month.

The homepage can reuse the `programm` snippet in preview mode to show the next
three performances. The `stmcalendar` block is available on the `programm` and
`stmcalendar` page blueprints. Add the Eventim calendar block in the Panel to
show events in a month grid; selecting an event opens its generated event page
when linked to an arrangement. If no arrangement is linked, the calendar shows
the info message "Das Arrangement »{event title}« muss zuerst unter
»Arrangements« angelegt und mit Eventim verknüpft werden."

## Kirby routes

All routes are relative to the Kirby site base URL:

| Route | Response |
| --- | --- |
| `GET /stm/eventim-export` | Cached Eventim XML. Returns `502` if the upstream request fails. |
| `GET /stm/eventim-ids` | JSON array of unique `{ "value", "text" }` choices for the arrangement Eventim ID field. Returns an empty array if fetching Eventim fails. |
| `GET /stm/eventim-productions` | JSON array of unique production `{ "value", "text" }` choices from the shared cached export. Returns `502` if the export is unavailable or invalid. |
| `GET /stm/page-for-event/{id}` | JSON `{ "url", "title" }` for the first matching arrangement, or JSON `null` if there is no match. |
| `GET /stm/event-page/{id}/{date}` | JSON `{ "url" }` for the generated event page matching the Eventim ID and `YYYY-MM-DD` date. Returns `404` with `code: "arrangement_required"` if no arrangement is linked, or `code: "event_not_found"` if the arrangement exists but the date is missing. |

## Plugin structure

- `index.php` registers the Kirby routes, collection, page model, templates,
  blueprints, and block snippet.
- `models/ProgrammPage.php` supplies upcoming Eventim performances to the
  programme page and homepage preview.
- `models/StmcalendarArrangementPage.php` reads Theasoft CSV data and builds
  virtual event child pages from Eventim.
- `models/StmcalendarArrangementEventPage.php` initializes the mixed content
  layer, including when Kirby clones an event during a Panel save.
- `src/MixedStorage.php` merges local and virtual fields and only writes local
  fields to disk.
- `templates/pages/programm.php` is the programme page template; it uses the
  `programm` and `programm-month` snippets.
- `templates/pages/stmcalendar.php` renders the month-grouped programme.
- `templates/pages/stmcalendar_arrangement.php` renders editorial details and
  upcoming dates for one arrangement.
- `blueprints/pages/programm.yml` defines the programme page's Panel
  information field.
- `src/components/blocks/calendar.vue` implements the Panel calendar block;
  clicking an event opens its generated event page. `src/index.js` registers
  the block.
- `blueprints/` defines the calendar, arrangement, event, and block fields.

## Testing mixed content

From the website root, run `php site/plugins/stm-api/tests/mixed-content.php`.
The test uses temporary content and a fixture feed to check local descriptions,
files, UUIDs, Panel saves, unpublished changes, and updated Eventim data without
modifying the site's content.
Run `php site/plugins/stm-api/tests/programm-tags.php` to check per-date
editorial tags and production-linked performances in the programme.
Run `node --test site/plugins/stm-api/tests/calendar.test.cjs` from the website
root to check calendar click feedback and navigation.

## Building the Panel assets

From this directory:

```sh
npm run build
```

For development with a file watcher:

```sh
npm run dev
```

## Deployment note

The live site is managed through Plesk Git integration and is separate from
the main website. Verify the deployment target before making production
changes.
