<?php

declare(strict_types=1);

namespace Mignuti\Geo\EventListener;

use Mignuti\Geo\Analysis\Messages;
use Mignuti\Geo\Analysis\PageAnalysis;
use Mignuti\Geo\Analysis\ResultRepository;
use Mignuti\Geo\Controller\AjaxController;
use Mignuti\Geo\Domain\Settings;
use TYPO3\CMS\Backend\Controller\Event\ModifyPageLayoutContentEvent;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Page module: compact GEO traffic light ("AI visibility") above the content with the most important open points.
 * Sits below the box of Mignuti SEO when both are installed. Never waits for a check: an outdated result is renewed
 * in the background (box.js) and then replaced.
 */
final class PageModuleHeader
{
    public function __invoke(ModifyPageLayoutContentEvent $event): void
    {
        if (!\Mignuti\Geo\Feature::trafficLightEnabled()) {
            return; // Pro function (WORD-167) – nothing in the page module without licence.
        }
        try {
            $html = $this->box($event);
        } catch (\Throwable) {
            $html = '';
        }
        if ($html !== '') {
            GeneralUtility::makeInstance(PageRenderer::class)->addCssFile('EXT:mignuti_geo/Resources/Public/Css/geo.css');
            $event->addHeaderContent($html);
        }
    }

    private function box(ModifyPageLayoutContentEvent $event): string
    {
        $request = $event->getRequest();
        $id = (int) ($request->getQueryParams()['id'] ?? 0);
        if ($id <= 0) {
            return '';
        }
        $language = 0;
        $moduleData = $request->getAttribute('moduleData');
        if (\is_object($moduleData) && method_exists($moduleData, 'get')) {
            $language = (int) $moduleData->get('language', 0);
        }
        $uid = $id;
        if ($language > 0) {
            $qb = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('pages');
            $qb->select('uid')->from('pages')->where(
                $qb->expr()->eq('l10n_parent', $qb->createNamedParameter($id, Connection::PARAM_INT)),
                $qb->expr()->eq('sys_language_uid', $qb->createNamedParameter($language, Connection::PARAM_INT))
            );
            if ($GLOBALS['TCA']['pages']['ctrl']['versioningWS'] ?? false) {
                $qb->andWhere($qb->expr()->eq('t3ver_wsid', 0));
            }
            $translated = $qb->executeQuery()->fetchOne();
            $uid = $translated ? (int) $translated : $id;
        }
        if (!AjaxController::mayRead($uid)) {
            return '';
        }
        $record = BackendUtility::getRecord('pages', $id, 'uid,doktype');
        try {
            $settings = Settings::forSite(GeneralUtility::makeInstance(SiteFinder::class)->getSiteByPageId($id));
        } catch (\Throwable) {
            return '';
        }
        if (!\is_array($record) || !\in_array((int) $record['doktype'], $settings->doktypes(), true)) {
            return '';
        }
        $stored = GeneralUtility::makeInstance(ResultRepository::class)->get($uid);
        $stale = GeneralUtility::makeInstance(PageAnalysis::class)->isStale($uid, $stored);
        $html = self::render($uid, $id, $stored, (string) $request->getUri(), $stale ? ($stored === null ? 'first' : 'updating') : '');
        if ($stale) {
            GeneralUtility::makeInstance(PageRenderer::class)->loadJavaScriptModule('@mignuti/geo/box.js');
        }

        return $html;
    }

    /** @param array<string, mixed>|null $stored */
    public static function render(int $uid, int $id, ?array $stored, string $returnUrl, string $pending = ''): string
    {
        $m = new Messages();
        $uriBuilder = GeneralUtility::makeInstance(UriBuilder::class);
        $edit = (string) $uriBuilder->buildUriFromRoute('record_edit', ['edit' => ['pages' => [$uid => 'edit']], 'returnUrl' => $returnUrl]);
        $overview = (string) $uriBuilder->buildUriFromRoute('web_mignutigeo', ['id' => $id, 'tab' => 'pages']);
        $status = $stored !== null ? (string) $stored['status'] : 'none';
        $attrs = '';
        if ($pending !== '') {
            $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
            $token = $request instanceof \Psr\Http\Message\ServerRequestInterface ? AjaxController::formProtection($request)->generateToken('mignuti_geo', 'analyze_ajax') : '';
            $attrs = ' data-mgeo-box="' . htmlspecialchars((string) $uriBuilder->buildUriFromRoute('ajax_mignuti_geo_box')) . '"'
                . ' data-uid="' . $uid . '" data-id="' . $id . '" data-token="' . htmlspecialchars($token) . '"'
                . ' data-return-url="' . htmlspecialchars($returnUrl) . '" data-failed="' . htmlspecialchars($m->label('box.failed')) . '" aria-busy="true"';
        }
        $icons = ['good' => '✓', 'ok' => '!', 'bad' => '✕', 'info' => 'i'];
        $h = '<div class="mgeo-box mgeo-box--' . htmlspecialchars($status) . ($pending !== '' ? ' mgeo-box--pending' : '') . '" role="status"' . $attrs . '>';
        $h .= '<span class="mgeo-light mgeo-light--' . htmlspecialchars($pending === 'first' ? 'checking' : $status) . '" aria-hidden="true"><span class="mgeo-lamp mgeo-lamp--bad"></span><span class="mgeo-lamp mgeo-lamp--ok"></span><span class="mgeo-lamp mgeo-lamp--good"></span></span>';
        $h .= '<div class="mgeo-box-text">';
        if ($stored === null) {
            $h .= '<p class="mgeo-box-title">' . htmlspecialchars($m->label('box.first')) . '</p>';
        } else {
            $h .= '<p class="mgeo-box-title">' . htmlspecialchars($m->label('box.title', $m->status($status), (int) $stored['score'])) . '</p>';
            $h .= '<span class="mgeo-small">' . htmlspecialchars($pending === 'updating' ? $m->label('box.updating')
                : $m->label('summary', (int) $stored['problems'], (int) $stored['improvements']) . ' · ' . $m->label('box.analyzed', BackendUtility::datetime((int) $stored['analyzed']))) . '</span>';
            $open = array_values(array_filter($m->checks($stored['checks']), static fn (array $c): bool => $c['status'] === 'bad' || $c['status'] === 'ok'));
            if ($open !== []) {
                $h .= '<ul>';
                foreach (\array_slice($open, 0, 3) as $c) {
                    $h .= '<li><span class="mgeo-icon mgeo-icon--' . htmlspecialchars($c['status']) . '" aria-hidden="true">' . $icons[$c['status']] . '</span><span><span class="visually-hidden">' . htmlspecialchars($m->label('icon.' . $c['status'])) . ': </span>'
                        . htmlspecialchars($c['title'] . ': ' . $c['text']) . '</span></li>';
                }
                $h .= '</ul>';
                if (\count($open) > 3) {
                    $h .= '<span class="mgeo-small">' . htmlspecialchars($m->label('box.more', \count($open) - 3)) . '</span>';
                }
            }
        }
        $h .= '</div><div class="mgeo-box-actions"><a class="btn btn-default btn-sm" href="' . htmlspecialchars($edit) . '">' . htmlspecialchars($m->label('box.edit')) . '</a>';
        $h .= '<a class="btn btn-default btn-sm" href="' . htmlspecialchars($overview) . '">' . htmlspecialchars($m->label('box.overview')) . '</a></div></div>';

        return $h;
    }
}
