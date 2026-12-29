<?php

/**
 * Launch Report for Matomo
 *
 * @link https://launchyay.com
 * @license MIT
 */

namespace Piwik\Plugins\LaunchReport;

use Piwik\API\Request;
use Piwik\Common;
use Piwik\DataTable;
use Piwik\DataTable\Row;
use Piwik\Period;
use Piwik\Period\Factory;
use Piwik\Period\Range;
use Piwik\Piwik;
use Piwik\Site;

/**
 * Where the visits of a day came from, next to what is usual for that source on the same weekday.
 *
 * @method static \Piwik\Plugins\LaunchReport\API getInstance()
 */
class API extends \Piwik\Plugin\API
{
    /** Reports of Matomo itself that hold one row per source. */
    private const SOURCES = [
        'search' => 'Referrers.getSearchEngines',
        'website' => 'Referrers.getWebsites',
        'social' => 'Referrers.getSocials',
        'ai' => 'Referrers.getAIAssistants',
        'campaign' => 'Referrers.getCampaigns',
    ];

    /**
     * Visits per source, what is usual for that source, and the difference.
     *
     * Usual is the average of the periods before: for a day the same weekday in the four weeks before,
     * for a week the four weeks before, for a month the three months before, for a year the year before.
     *
     * @param int|string $idSite one website
     * @param string $period day, week, month, year or range
     * @param string $date
     * @param string|null $segment
     * @return DataTable|DataTable\Map
     */
    public function getSources($idSite, string $period, string $date, ?string $segment = null)
    {
        Piwik::checkUserHasViewAccess($idSite);

        $ids = Site::getIdSitesFromIdSitesString($idSite);
        if (count($ids) !== 1) {
            throw new \Exception(Piwik::translate('LaunchReport_OneWebsite'));
        }
        $idSite = (int) reset($ids);
        $zone = Site::getTimezoneFor($idSite);

        if (Period::isMultiplePeriod($date, $period)) {
            $map = new DataTable\Map();
            $map->setKeyName('date');
            foreach ((new Range($period, $date, $zone))->getSubperiods() as $one) {
                $map->addTable($this->compare($idSite, $one, $segment), $one->getPrettyString());
            }
            return $map;
        }

        return $this->compare($idSite, Factory::makePeriodFromQueryParams($zone, $period, $date), $segment);
    }

    private function compare(int $idSite, Period $now, ?string $segment): DataTable
    {
        $rows = $this->visits($idSite, $now->getLabel(), $now->getRangeString(), $now->getDateStart()->toString(), $segment);
        $before = $this->periodsBefore($idSite, $now);
        $sums = [];
        foreach ($before as [$from, $to]) {
            foreach ($this->visits($idSite, $now->getLabel(), "$from,$to", $from, $segment) as $key => $row) {
                $sums[$key] = ($sums[$key] ?? 0) + $row['visits'];
                $rows[$key] = $rows[$key] ?? ['visits' => 0] + $row;
            }
        }

        $table = new DataTable();
        $total = $usualTotal = 0;
        foreach ($rows as $key => $row) {
            $usual = $before ? ($sums[$key] ?? 0) / count($before) : 0;
            $total += $row['visits'];
            $usualTotal += $usual;
            $table->addRow(new Row([
                Row::COLUMNS => [
                    'label' => $row['label'],
                    'nb_visits' => $row['visits'],
                    'usual' => round($usual, 1),
                    'extra' => round($row['visits'] - $usual, 1),
                ],
                Row::METADATA => array_filter(['source' => $row['source'], 'logo' => $row['logo']]),
            ]));
        }
        $table->setMetadata(DataTable::TOTAL_ROWS_BEFORE_LIMIT_METADATA_NAME, count($rows));
        $table->setMetadata('launch_total', $total);
        $table->setMetadata('launch_usual', round($usualTotal, 1));
        $table->setMetadata('launch_compared', count($before));

        return $table;
    }

    /**
     * @return array<string, array{label: string, source: string, visits: int, logo: ?string}>
     */
    private function visits(int $idSite, string $period, string $range, string $day, ?string $segment): array
    {
        $ask = function (string $method, array $more = []) use ($idSite, $period, $range, $day, $segment): DataTable {
            return Request::processRequest($method, $more + [
                'idSite' => $idSite,
                'period' => $period,
                'date' => $period === 'range' ? $range : $day,
                'segment' => $segment,
                'filter_limit' => -1,
            ], []);
        };

        $rows = [];
        foreach ($ask('Referrers.getReferrerType', ['_setReferrerTypeLabel' => 0])->getRows() as $row) {
            if ((int) $row->getColumn('label') === Common::REFERRER_TYPE_DIRECT_ENTRY) {
                $rows['direct'] = [
                    'label' => Piwik::translate('Referrers_DirectEntry'),
                    'source' => 'direct',
                    'visits' => (int) $row->getColumn('nb_visits'),
                    'logo' => null,
                ];
            }
        }
        foreach (self::SOURCES as $source => $method) {
            if ($source === 'ai' && !method_exists(\Piwik\Plugins\Referrers\API::class, 'getAIAssistants')) {
                continue; // older Matomo counts these among the websites
            }
            foreach ($ask($method)->getRows() as $row) {
                $label = (string) $row->getColumn('label');
                $visits = (int) $row->getColumn('nb_visits');
                if ($label === '' || $label === '-1' || $visits === 0) {
                    continue;
                }
                $rows["$source $label"] = [
                    'label' => $source === 'campaign' ? Piwik::translate('LaunchReport_Campaign', $label) : $label,
                    'source' => $source,
                    'visits' => $visits,
                    'logo' => $row->getMetadata('logo') ?: null,
                ];
            }
        }
        return $rows;
    }

    /**
     * The periods to compare with, without those from before the website was measured.
     *
     * @return array<int, array{string, string}>
     */
    private function periodsBefore(int $idSite, Period $now): array
    {
        $start = $now->getDateStart();
        $end = $now->getDateEnd();
        $born = substr((string) Site::getCreationDateFor($idSite), 0, 10);
        $found = [];
        switch ($now->getLabel()) {
            case 'month':
                $times = 3;
                break;
            case 'year':
                $times = 1;
                break;
            default:
                $times = 4;
        }
        for ($i = 1; $i <= $times; $i++) {
            if ($now->getLabel() === 'month') {
                $from = $start->subMonth($i);
                $to = $start->subMonth($i - 1)->subDay(1);
            } elseif ($now->getLabel() === 'year') {
                $from = $start->subYear($i);
                $to = $start->subDay(1);
            } else {
                // whole weeks back, so that a Tuesday is held against Tuesdays
                $days = 7 * $i * (int) max(1, ceil($now->getNumberOfSubperiods() / 7));
                $from = $start->subDay($days);
                $to = $end->subDay($days);
            }
            if ($from->toString() >= $born) {
                $found[] = [$from->toString(), $to->toString()];
            }
        }
        return $found;
    }
}
