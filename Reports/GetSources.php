<?php

/**
 * Launch Report for Matomo
 *
 * @link https://launchyay.com
 * @license MIT
 */

namespace Piwik\Plugins\LaunchReport\Reports;

use Piwik\DataTable;
use Piwik\Piwik;
use Piwik\Plugin\Report;
use Piwik\Plugin\ViewDataTable;
use Piwik\Plugins\CoreVisualizations\Visualizations\HtmlTable;
use Piwik\Plugins\Referrers\Columns\Referrer;

class GetSources extends Report
{
    protected function init()
    {
        parent::init();

        $this->name = Piwik::translate('LaunchReport_Name');
        $this->documentation = Piwik::translate('LaunchReport_Documentation');
        $this->dimension = new Referrer();
        $this->categoryId = 'Referrers_Referrers';
        $this->subcategoryId = 'LaunchReport_Name';
        $this->order = 30;
        $this->metrics = ['nb_visits', 'usual', 'extra'];
        $this->processedMetrics = [];
        $this->defaultSortColumn = 'extra';
        $this->supportsFlatten = false;
    }

    public function getDefaultTypeViewDataTable()
    {
        return HtmlTable::ID;
    }

    public function getMetrics()
    {
        return [
            'nb_visits' => Piwik::translate('General_ColumnNbVisits'),
            'usual' => Piwik::translate('LaunchReport_Usual'),
            'extra' => Piwik::translate('LaunchReport_Extra'),
        ];
    }

    protected function getMetricsDocumentation()
    {
        return [
            'nb_visits' => Piwik::translate('General_ColumnNbVisitsDocumentation'),
            'usual' => Piwik::translate('LaunchReport_UsualDocumentation'),
            'extra' => Piwik::translate('LaunchReport_ExtraDocumentation'),
        ];
    }

    public function configureView(ViewDataTable $view)
    {
        $view->config->columns_to_display = ['label', 'nb_visits', 'usual', 'extra'];
        $view->config->addTranslations(['label' => $this->dimension->getName()] + $this->getMetrics());
        $view->config->metrics_documentation = $this->getMetricsDocumentation();
        $view->config->show_exclude_low_population = false;
        $view->config->show_table_all_columns = false;
        $view->config->show_all_views_icons = false;
        $view->config->show_insights = false;
        $view->config->show_flatten_table = false;
        $view->config->disable_row_evolution = true;
        $view->requestConfig->filter_sort_column = 'extra';
        $view->requestConfig->filter_sort_order = 'desc';
        $view->requestConfig->filter_limit = 25;

        $view->config->filters[] = function ($table) use ($view) {
            if (!$table instanceof DataTable || $table->getMetadata('launch_total') === false) {
                return;
            }
            $compared = (int) $table->getMetadata('launch_compared');
            $view->config->show_footer_message = $compared === 0
                ? Piwik::translate('LaunchReport_NothingToCompare')
                : Piwik::translate('LaunchReport_InAll', [
                    $table->getMetadata('launch_total'),
                    $table->getMetadata('launch_usual'),
                    $compared,
                ]);
        };
    }
}
