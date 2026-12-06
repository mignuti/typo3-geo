# Changelog – mignuti_geo

## 1.2.1 – 2026-12-06

- Licence card: keys without expiry date (unlimited licences) show „Pro active – without expiry date“ instead of an empty date.
- LICENSE contains the full text of the GNU GPL v2 (was a short notice with a link).

## 1.2.0 – 2026-12-04

Free and Pro (WORD-167, epic WORD-166). One licence key „Mignuti SEO + GEO Pro“ for Mignuti GEO and Mignuti SEO,
checked offline (Ed25519 signature, needs PHP ext-sodium) – nothing is sent anywhere.

- **Free** without a key: AI crawler rules in robots.txt, llms.txt / llms-full.txt for pages, Markdown versions,
  structured data, module overview and crawler list.
- **Pro** with a key: GEO traffic light per page (module list, page properties, page module, `mignuti-geo:analyze`),
  statistics of AI crawler and AI assistant visits (counting and display), detail pages of records. Without a key
  these are switched off – nothing is counted, stored numbers and results stay; the command only prints a note.
- **Licence card** at the end of the module (status, „valid until“, key form for system maintainers); extension
  setting `licenseKey` or environment variable `MIGNUTI_LICENSE_KEY`. Staging/local hosts need no key; after expiry the
  extension falls back to the free version until the licence is renewed.

## 1.1.0 – 2026-12-04

- **Detail pages of records** (WORD-165, Pro – unlocking follows with WORD-167, until then on): study programmes, news
  and other pages that one plugin renders for many records. Sources per site (`mignutiRecordPages`, same list as
  Mignuti SEO): XML sitemap (index, filters) or records + site router (several arguments, EXT:news preset). llms.txt
  gets one section per source, llms-full.txt their content from the last check, the module a group per source with GEO
  traffic light, step check and CSV, the console command checks them. New table `tx_mignutigeo_record` (run „Analyze
  database structure“ after the update). Central switch `Mignuti\Geo\Feature::recordPagesEnabled()`.
- Markdown versions on route enhancer URLs: title from the page's H1 (not the plugin page), `.html` suffix supported;
  PageTypeSuffix `/` (`…/index.md`) tested.
- robots.txt file in the public folder: only a note (no warning) when it already blocks every crawler Mignuti GEO
  would block, otherwise the warning names the missing ones; the AI search check reads that file, because it is what
  crawlers get.

## 1.0.1 – 2026-12-04

- Backend module: section „Quick start & help“ (three steps, help and support links) and a footer line „Mignuti GEO 1.0.1 · a
  product of Mignuti Media · Help & contact“ with a small logo (WORD-162). The logo is a file of the extension, links are
  plain links with UTM parameters – nothing is loaded from or sent to third parties.

## 1.0.0 – 2026-12-04

First release (WORD-157), TYPO3 12.4 / 13.4 / 14.3.

- AI crawler rules in robots.txt (training / AI search / fetch on request + single rules; default: nothing blocked),
  appended to the static route of the site configuration.
- `/llms.txt`, `/llms-full.txt` per language base; Markdown versions (`….md`, `/index.md`) rendered as an anonymous
  visitor, `noindex` + canonical link; only public pages.
- Structured data without duplicates: Organization/WebSite (start page), Article, BreadcrumbList, FAQPage.
- GEO traffic light (answer readiness, 13 checks) in the page properties (tab "AI visibility") and the page module;
  backend module "KI-Sichtbarkeit" (overview, crawlers, pages with step check and CSV export).
- Privacy-friendly statistics of AI crawler visits and visitors from AI assistants (daily totals, no IP, no cookies).
- Command `mignuti-geo:analyze` (schedulable).
- Platform-neutral core shared with the WordPress plugin "Mignuti GEO" (`typo3/tools/sync-geo-core.py`).
- English + German.
