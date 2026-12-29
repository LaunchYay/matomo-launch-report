## How the usual number is made

| You choose | It is compared with |
|---|---|
| a day | the same weekday in the four weeks before |
| a week | the four weeks before |
| a month | the three months before |
| a year | the year before |
| a range | ranges of the same length, whole weeks earlier, so that weekdays match |

Periods from before your website was measured are left out. The line under the table says how many periods were compared.

## Good to know

* Today isn't over yet, so its numbers are low next to four whole days.
* A source below zero brought fewer visits than usual.
* A source that you see for the first time has a usual number of 0, so all its visits are above usual.
* Links in apps and mail programs often send no referrer. Those visits stand under *Direct Entry*. A campaign address (`?mtm_campaign=launch`) makes them visible.

## In the API

`index.php?module=API&method=LaunchReport.getSources&idSite=1&period=day&date=2026-05-05&format=json`
