<?php

declare(strict_types=1);

namespace Mignuti\Geo\Form;

use Mignuti\Geo\Analysis\Messages;
use Mignuti\Geo\Controller\AjaxController;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Form\Element\AbstractFormElement;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Page properties, tab "AI visibility": GEO traffic light with all checks. The markup is a shell; analysis.js asks
 * the AJAX route for the result (the form opens without waiting) – no inline script or style (backend CSP).
 */
final class AnalysisElement extends AbstractFormElement
{
    /** @return array<string, mixed> */
    public function render(): array
    {
        $result = $this->initializeResultArray();
        if (!\Mignuti\Geo\Feature::trafficLightEnabled()) {
            // WORD-167: Pro function – a short note instead of the traffic light.
            $result['html'] = '<p class="mig-pro-locked" data-mig-pro-locked="light">' . htmlspecialchars(\Mignuti\Geo\License\LicensePanel::t('proLocked')) . '</p>';

            return $result;
        }
        $row = $this->data['databaseRow'];
        $uid = (string) ($row['uid'] ?? '');
        $m = new Messages();
        $request = $this->data['request'] ?? ($GLOBALS['TYPO3_REQUEST'] ?? null);
        $protection = $request instanceof ServerRequestInterface ? AjaxController::formProtection($request) : FormProtectionFactory::get();
        $labels = [];
        foreach (['status.good', 'status.ok', 'status.bad', 'status.none', 'status.skip', 'status.checking', 'status.error', 'ui.refresh', 'ui.score',
            'ui.region', 'ui.unsaved', 'ui.showGood', 'ui.words', 'icon.good', 'icon.ok', 'icon.bad', 'icon.info', 'ui.intro'] as $k) {
            $labels[$k] = $m->label($k);
        }
        $attrs = [
            'class' => 'mgeo',
            'data-mgeo' => '1',
            'data-url' => (string) GeneralUtility::makeInstance(UriBuilder::class)->buildUriFromRoute('ajax_mignuti_geo_analyze'),
            'data-uid' => $uid,
            'data-token' => $protection->generateToken('mignuti_geo', 'analyze_ajax'),
            'data-labels' => (string) json_encode($labels, \JSON_UNESCAPED_UNICODE),
            'role' => 'region',
            'aria-label' => $labels['ui.region'],
        ];
        $html = '<div class="formengine-field-item t3js-formengine-field-item"><div';
        foreach ($attrs as $name => $value) {
            $html .= ' ' . $name . '="' . htmlspecialchars($value, \ENT_QUOTES) . '"';
        }
        $html .= '><p class="mgeo-intro">' . htmlspecialchars($labels['ui.intro']) . '</p><p class="mgeo-loading" role="status">' . htmlspecialchars($labels['status.checking']) . '</p></div></div>';
        $result['html'] = $html;
        $result['stylesheetFiles'][] = 'EXT:mignuti_geo/Resources/Public/Css/geo.css';
        $result['javaScriptModules'][] = JavaScriptModuleInstruction::create('@mignuti/geo/analysis.js');

        return $result;
    }
}
