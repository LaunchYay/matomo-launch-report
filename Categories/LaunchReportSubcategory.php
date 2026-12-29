<?php

/**
 * Launch Report for Matomo
 *
 * @link https://launchyay.com
 * @license MIT
 */

namespace Piwik\Plugins\LaunchReport\Categories;

use Piwik\Category\Subcategory;
use Piwik\Piwik;

class LaunchReportSubcategory extends Subcategory
{
    protected $categoryId = 'Referrers_Referrers';
    protected $id = 'LaunchReport_Name';
    protected $order = 50;

    public function getHelp()
    {
        return '<p>' . Piwik::translate('LaunchReport_Documentation') . '</p>';
    }
}
