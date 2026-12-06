# Mignuti GEO (TYPO3 extension `mignuti_geo`)

Helps AI search engines and assistants (ChatGPT search, Perplexity, Google AI Overviews, Claude, Copilot) find,
understand and quote a TYPO3 site – and shows how often they come by. Everything runs on your own server, without
external requests and without personal data. TYPO3 12.4, 13.4 and 14.3, PHP 8.1+.

GEO = Generative Engine Optimization. Nobody can promise that an assistant quotes a page; the extension takes care of
access, machine-readable facts and the content signals that make a page easier to quote.

## Features

| Area | What it does |
|---|---|
| **AI crawler rules** | Adds rules for AI crawlers to `robots.txt`: separate switches for **training** (GPTBot, ClaudeBot, Google-Extended, CCBot …), **AI search** (OAI-SearchBot, Claude-SearchBot, PerplexityBot …) and **fetches on request** (ChatGPT-User, Claude-User …), plus single rules. Default: nothing blocked. Allowed crawlers are not listed, so the existing rules of the site keep applying to them. |
| **llms.txt / llms-full.txt** | `/llms.txt` (table of contents following the page tree, pages hidden in menus under "Optional") and `/llms-full.txt` (text of all listed pages from the content elements, max. 2 MB), per language base (`/en/llms.txt`). Only public pages: not hidden, published, no access restriction, no `noindex`, not "left out for AI". |
| **Markdown versions** | Every listed page as Markdown: add `.md` to the address (start page `/index.md`). Rendered as an **anonymous visitor** (cookies are removed before TYPO3 logs anybody in), only the content area, `X-Robots-Tag: noindex` and `Link: rel="canonical"` to the HTML page. |
| **Structured data** | JSON-LD written into the page before it is cached (no cost on cached pages), **only types the page does not have yet**: Organization/LocalBusiness/… + WebSite on the start page (from the site settings), Article for pages marked as article (author, dates), BreadcrumbList, FAQPage from question headings with an answer (two or more). |
| **GEO traffic light** | Page properties, tab **"AI visibility"**: score 0–100, status as symbol + text, 13 checks in four groups (access, answers, content, trust) with concrete hints. Page module: compact box (renewed in the background, never blocks). Same core as the WordPress plugin "Mignuti GEO". |
| **Backend module** | Web → **KI-Sichtbarkeit**: overview (AI search access, files, AI crawler visits and visitors from AI assistants of the last 30 days, most read pages), crawler list with the resulting robots.txt block, all pages with traffic light (check in steps, filter, CSV export). |
| **Statistics** | Daily totals per AI crawler or AI assistant and path. No IP address, no user agent string, no cookie, no time of day. Retention 395 days (setting). |
| **Command** | `mignuti-geo:analyze [site] [--page=uid] [--all] [--details]` – schedulable, also removes old visit totals. |

Normal page requests: two string checks, no database query, the core is not even loaded (measured on TYPO3 12:
median TTFB of a cached page 14.0 ms with vs. 14.1 ms without the extension).

## Installation

```
composer require mignuti/typo3-geo
vendor/bin/typo3 extension:setup
```

Classic mode: copy to `typo3conf/ext/mignuti_geo`, activate in the extension manager, update the database.

TYPO3 13/14: add the site set **"Mignuti GEO" (`mignuti/geo`)** to the site (Site Management → Sites → Sets) to edit
the settings in Site Management → Settings. Without the set the defaults apply; settings in `settings.yaml` work in
every version.

Editors: grant the module "KI-Sichtbarkeit" and the fields `tx_mignutigeo_article`, `tx_mignutigeo_exclude` and
`tx_mignutigeo_analysis` (pages) in the backend user group.

## Settings (`mignutiGeo.*`)

| Key | Default | Meaning |
|---|---|---|
| `crawlersTraining` / `crawlersSearch` / `crawlersUser` | `allow` | `allow` or `block` per purpose |
| `crawlersOverrides` | – | e.g. `GPTBot:block, PerplexityBot:allow` |
| `llmsEnabled`, `llmsFullEnabled`, `markdownEnabled` | on | llms.txt, llms-full.txt, `.md` versions |
| `llmsSummary`, `llmsDetails`, `llmsMaxPages` | –, –, 200 | summary line (default: description of the start page), facts block, page limit |
| `schemaEnabled`, `schemaFaq`, `schemaBreadcrumb` | on | structured data |
| `orgType`, `orgName`, `orgDescription`, `orgLogo`, `orgEmail`, `orgPhone`, `orgStreet`, `orgZip`, `orgCity`, `orgRegion`, `orgCountry`, `orgSameAs` | Organization, site title | provider on the start page |
| `statsEnabled`, `statsRetentionDays` | on, 395 | statistics |
| `contentSelector` | `main` | content area (tag, `#id`, `.class`, several with commas) |
| `skipClasses` | – | ignore elements with these classes (consent placeholders of the Mignuti family always) |
| `doktypes` | `1` | page types that are checked and listed |
| `minWords`, `leadMaxWords`, `answerMaxWords`, `freshMonths`, `staleMonths`, `scoreGood`, `scoreOk` | 300, 80, 70, 12, 24, 75, 45 | thresholds of the traffic light |

TYPO3 12 example (`config/sites/<site>/settings.yaml`):

```yaml
mignutiGeo:
  crawlersTraining: block
  orgName: 'Example University'
  orgType: EducationalOrganization
  orgCity: Koblenz
```

Extension configuration (Admin Tools → Settings → Extension Configuration): `frontendBaseUrl` (internal address for the
page fetch of the check), `httpAuth` (`user:password` for staging behind Basic Auth), `fetchTimeout`, `verifyTls`.

## Detail pages of records (Pro)

Plugin pages with a route enhancer (study programmes, news, events …) are one page record but many URLs. Configured
per site, they get their own section per source in llms.txt (title + description from the record or from the last
check), their content (Markdown of the content area of the last check) in llms-full.txt, a GEO traffic light in the
module (tab "Pages", group per source) and in `mignuti-geo:analyze` (`--no-records` skips them). Markdown versions
work on route enhancer URLs (`…/course-12.md`, with PageTypeSuffix `/`: `…/course-12/index.md`, with `.html`:
`…/course-12.md`); their title is the page's H1.

```yaml
# config/sites/<site>/settings.yaml (TYPO3 12–14; in TYPO3 12 also possible under "settings:" in config.yaml)
mignutiRecordPages:
  # a) URLs from the XML sitemap – robust for routes with several arguments (city + course + focus …)
  - key: courses
    label: Study programmes
    source: sitemap
    sitemap: /sitemap.xml                # optional; default /sitemap.xml, then /?type=1533906435
    sitemapFilter: university_courses    # only child sitemaps whose URL contains this (list allowed)
    include: /studienfinder/             # optional: URL must contain this (list allowed); exclude: likewise
    detailPage: 8                        # optional: the plugin page – rows then also appear there in the module
  # b) URLs built from records with the site router
  - key: news
    preset: news                         # EXT:news: table, arguments, title/teaser fields
    detailPage: 12
    storagePid: 7
  - key: events
    source: records
    table: tx_myext_domain_model_event
    detailPage: 40
    arguments: { 'tx_myext_pi1[event]': '{uid}', 'tx_myext_pi1[city]': '{city}' }   # {field} of the record; {uid} = default-language uid
    titleField: title
    descriptionField: teaser
    storagePid: 41
    limit: 1000                          # per language, default 1000
```
Each URL is listed once (the first source that has it wins). `seo: false` / `geo: false` leaves a source out of one
extension; `mignutiSeo.recordPages` / `mignutiGeo.recordPages` replace the list for one extension. Records sources
respect hidden / start / end time / access groups / workspaces; translations get their language (`{uid}` is the uid of
the default-language record, `{_localizedUid}` the translation's own uid).

Pro function: switched in one place, `Mignuti\Geo\Feature::recordPagesEnabled()` – the licence
check follows with WORD-167; until then it is on.

## Licence: Free and Pro

**Free** (TER / Packagist, no key): AI crawler rules in robots.txt, llms.txt and llms-full.txt (pages), Markdown versions, structured data, overview and crawler list in the module.

**Mignuti SEO + GEO Pro** (one key for both extensions): detail pages of records (SEO + GEO), list editing of meta data
with CSV import, redirect assistant, orphaned pages / linking suggestions / competing pages, GEO traffic light per page,
statistics of AI crawlers and AI assistant visits. Prices (net plus VAT): 119 € per website and year (all domains of that one website, e.g. one per language),
agency 499 € per year for up to 25 instances.

- **Key:** *Admin Tools/System → Settings → Extension Configuration → mignuti_seo or mignuti_geo → licenseKey* (one is
  enough, both extensions read either), the licence card at the end of the modules (system maintainers), or the
  environment variable `MIGNUTI_LICENSE_KEY` (wins; useful for deployments).
- **Offline check:** the key `MIGP1-<payload>.<signature>` is an Ed25519-signed JSON (customer, type site / agency /
  customer / trial, domains, expiry). Nothing is sent to Mignuti Media; PHP `ext-sodium` is needed (standard in PHP).
- **Domains:** a key for `example.org` covers `www.example.org` and all subdomains. Checked are the current request
  host and the base hosts of all sites – the backend may run on another host. Agency keys are not bound to a domain.
- **Free without a key:** Application Context Development/Testing and local/staging hosts (`localhost`, `*.local`,
  `*.test`, `*.ddev.site`, `staging.*`, `stage.*`, `dev.*`, `*.qat.*`, `*.uat.*`, `preview.*` …). Private IP addresses
  are not treated as staging.
- **Expiry:** when a licence (site, agency, customer or 30-day trial) ends, the extensions fall back to the free
  version – they keep running, only the Pro functions switch off until the key is renewed. Data and settings are
  never deleted.
- Central switches: `Classes/Feature.php`; licence logic `Classes/License/License.php` (source in EXT:mignuti_seo,
  copied to EXT:mignuti_geo by `python typo3/tools/sync-license.py`).
- Issuing keys (Mignuti Media only): `php typo3/tools/license/mignuti-license.php issue …` – private key and register
  outside the repository.

## Notes

- **robots.txt**: the rules are appended to the static route `robots.txt` of the site configuration. Without such a
  route, `/robots.txt` is only answered when a crawler is blocked (`User-agent: *` / `Disallow:` + the block). A
  physical `robots.txt` in the public folder is sent by the web server and wins – the module warns about it, or only
  notes it when the file already blocks every crawler Mignuti GEO would block. The AI search check then reads that file.
- **llms.txt** is a proposed standard; large AI search engines do not rely on it. It is offered because it costs
  nothing – it is no shortcut to more visibility.
- Below a page that is not public (hidden, access restricted, not yet published), nothing is listed in llms.txt
  (stricter than TYPO3, never too much). The Markdown version of such a child page follows TYPO3's own rules.
- Requests answered by a cache in front of TYPO3 (reverse proxy, static file cache such as staticfilecache) are not
  counted in the statistics.
- The check fetches the rendered page with a signed header (valid 1–2 minutes, bound to the path) so hidden pages can
  be checked before publishing; the result never enters the page cache. Without the frontend (Basic Auth, access
  restriction) it falls back to the content element records.
- With **Mignuti SEO** installed, both traffic lights work side by side (tab SEO and tab "AI visibility", two boxes in
  the page module).

## License

GPL-2.0-or-later · Mignuti Media, Eduard Ditler, Pfarrer-Mengesstr. 5, 56112 Lahnstein, Germany · media@mignuti.com
