<?php

declare(strict_types=1);

namespace Mignuti\Geo\Controller;

use Mignuti\Geo\Analysis\Messages;
use Mignuti\Geo\Analysis\PageAnalysis;
use Mignuti\Geo\Analysis\ResultRepository;
use Mignuti\Geo\Domain\Llms;
use Mignuti\Geo\EventListener\PageModuleHeader;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\FormProtection\AbstractFormProtection;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Backend AJAX: GEO check of one page (page properties) and renewal of the page module box. CSRF token of the backend
 * user session in the header X-Mignuti-Geo-Token; only for backend users who may see the page.
 */
final class AjaxController
{
    public function analyzeAction(ServerRequestInterface $request): ResponseInterface
    {
        $body = self::body($request);
        if (!self::formProtection($request)->validateToken($request->getHeaderLine('X-Mignuti-Geo-Token'), 'mignuti_geo', 'analyze_ajax')) {
            return new JsonResponse(['error' => 'token'], 403);
        }
        if (!\Mignuti\Geo\Feature::trafficLightEnabled()) {
            return new JsonResponse(['error' => 'pro', 'message' => \Mignuti\Geo\License\LicensePanel::t('proLocked')], 403);
        }
        $uid = (int) ($body['uid'] ?? 0);
        if ($uid <= 0 || !self::mayRead($uid)) {
            return new JsonResponse(['error' => 'access'], 403);
        }
        $analysis = GeneralUtility::makeInstance(PageAnalysis::class)->run($uid, true, empty($body['refresh']));

        return new JsonResponse(self::present($analysis, new Messages()));
    }

    public function boxAction(ServerRequestInterface $request): ResponseInterface
    {
        $body = self::body($request);
        if (!self::formProtection($request)->validateToken($request->getHeaderLine('X-Mignuti-Geo-Token'), 'mignuti_geo', 'analyze_ajax')) {
            return new JsonResponse(['error' => 'token'], 403);
        }
        if (!\Mignuti\Geo\Feature::trafficLightEnabled()) {
            return new JsonResponse(['html' => '']);
        }
        $uid = (int) ($body['uid'] ?? 0);
        $id = (int) ($body['id'] ?? 0);
        if ($uid <= 0 || $id <= 0 || !self::mayRead($uid)) {
            return new JsonResponse(['error' => 'access'], 403);
        }
        $run = GeneralUtility::makeInstance(PageAnalysis::class)->run($uid, true, false);
        if (!empty($run['skip']) || isset($run['error'])) {
            return new JsonResponse(['html' => '']);
        }
        $stored = GeneralUtility::makeInstance(ResultRepository::class)->get($uid);

        return new JsonResponse(['html' => PageModuleHeader::render($uid, $id, $stored, GeneralUtility::sanitizeLocalUrl((string) ($body['returnUrl'] ?? '')))]);
    }

    /** @return array<string, mixed> */
    private static function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();
        if (!\is_array($body) || $body === []) {
            $body = json_decode((string) $request->getBody(), true);
        }

        return \is_array($body) ? $body : [];
    }

    public static function formProtection(ServerRequestInterface $request): AbstractFormProtection
    {
        if (method_exists(FormProtectionFactory::class, 'createFromRequest')) {
            return GeneralUtility::getContainer()->get(FormProtectionFactory::class)->createFromRequest($request);
        }

        return FormProtectionFactory::get();
    }

    public static function mayRead(int $uid): bool
    {
        $user = $GLOBALS['BE_USER'] ?? null;
        if (!$user instanceof BackendUserAuthentication) {
            return false;
        }
        $record = BackendUtility::getRecord('pages', $uid, 'uid,pid,sys_language_uid,l10n_parent');
        if (!\is_array($record)) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }
        $default = (int) $record['sys_language_uid'] > 0 ? (int) $record['l10n_parent'] : $uid;

        return $user->check('tables_select', 'pages')
            && BackendUtility::readPageAccess($default, $user->getPagePermsClause(Permission::PAGE_SHOW)) !== false
            && $user->checkLanguageAccess((int) $record['sys_language_uid']);
    }

    /**
     * @param array<string, mixed> $analysis
     * @return array<string, mixed>
     */
    public static function present(array $analysis, Messages $m): array
    {
        if (isset($analysis['error'])) {
            return ['error' => $analysis['error'], 'message' => $m->label('error.' . $analysis['error'])];
        }
        $out = ['uid' => $analysis['uid'], 'url' => $analysis['url'] ?? '', 'skip' => (bool) $analysis['skip']];
        if ($analysis['skip']) {
            return $out + ['status' => 'skip', 'statusLabel' => $m->label('status.skip'), 'notes' => [$m->label('note.skip.' . $analysis['reason'])]];
        }
        $r = $analysis['result'];
        $groups = [];
        foreach ($m->checks($r['checks']) as $c) {
            $groups[$c['group']][] = $c;
        }
        $ordered = [];
        foreach (Messages::GROUPS as $g) {
            if (isset($groups[$g])) {
                $ordered[] = ['id' => $g, 'title' => $m->label('group.' . $g), 'checks' => $groups[$g]];
            }
        }
        $notes = [];
        if ($analysis['source'] === 'records') {
            $notes[] = $m->label('note.records', (string) $analysis['fetchError']);
        } elseif (!$analysis['scopeFound']) {
            $notes[] = $m->label('note.scope', (string) ($analysis['settings']['contentSelector'] ?? 'main'));
        }
        if ($r['stats']['blocked'] !== []) {
            $notes[] = $m->label('note.blocked', implode(', ', $r['stats']['blocked']));
        }
        $links = [];
        if (!empty($analysis['settings']['markdownEnabled']) && ($analysis['url'] ?? '') !== '') {
            $links[] = ['href' => Llms::markdownUrl((string) $analysis['url']), 'label' => $m->label('ui.markdown')];
        }

        return $out + [
            'status' => $r['status'],
            'statusLabel' => $m->status($r['status']),
            'score' => $r['score'],
            'summary' => $m->label('summary', $r['stats']['problems'], $r['stats']['improvements']),
            'words' => $r['words'],
            'groups' => $ordered,
            'notes' => $notes,
            'links' => $links,
            'source' => $analysis['source'],
        ];
    }
}
